#!/usr/bin/env python3
"""Require exact HTTP responses and graceful TCP closure from the production guest proxy using a disposable PTY and local sockets."""
import gzip
import json
import os
import pathlib
import pty
import random
import select
import socket
import struct
import subprocess
import tempfile
import threading
import time

SOURCE = pathlib.Path("scripts/qemu-guest-serial-http-proxy.c").read_text()

def exact_read(fd, n):
    result = bytearray()
    while len(result) < n:
        chunk = os.read(fd, n-len(result))
        if not chunk:
            raise EOFError("PTY EOF")
        result.extend(chunk)
    return bytes(result)

def exact_write(fd, value):
    while value:
        n = os.write(fd, value)
        value = value[n:]

def scenario(root, variant, encoding, n, delayed):
    master, slave = pty.openpty()
    with socket.socket() as reserve:
        reserve.bind(("127.0.0.1", 0))
        port = reserve.getsockname()[1]
    marker = root / "ready"
    marker.unlink(missing_ok=True)
    source = SOURCE.replace('"/dev/hvc0"', json.dumps(os.ttyname(slave)))
    source = source.replace('"10.0.2.100"', '"127.0.0.1"')
    source = source.replace("htons(8080)", f"htons({port})")
    source = source.replace('"/tmp/mcp-serial-listener-ready"', json.dumps(str(marker)))
    cfile = root / "proxy.c"
    binary = root / "proxy"
    cfile.write_text(source)
    subprocess.run(["cc","-O2","-Wall","-Wextra","-Werror",str(cfile),"-o",str(binary)],check=True)
    body = random.Random(123).randbytes(n)
    wire = gzip.compress(body,mtime=0) if encoding == "gzip" else body
    response = (
        "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n"
        + ("Content-Encoding: gzip\r\n" if encoding=="gzip" else "")
        + f"Content-Length: {len(wire)}\r\nConnection: close\r\nCache-Control: no-store\r\n\r\n"
    ).encode() + wire
    assert len(response)<=2105344
    error=[]
    def serial():
        try:
            length=struct.unpack("!I",exact_read(master,4))[0]
            assert exact_read(master,length)==b"GET / HTTP/1.1"
            exact_write(master,struct.pack("!I",len(response))+response)
        except Exception as exc:
            error.append(type(exc).__name__)
    proc=subprocess.Popen([str(binary)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    thread=None
    data=bytearray()
    end="unknown"
    try:
        until=time.monotonic()+5
        while not marker.exists():
            if proc.poll() is not None or time.monotonic()>until:
                raise RuntimeError("proxy failed readiness")
            time.sleep(.01)
        # Rejected incomplete/oversized headers must not produce any serial
        # request. A subsequent valid request on the same proxy must work.
        if n == 4096:
            for label,request in (
                ("incomplete", b"GET / HTTP/1.1\r\nHost: localhost\r\n"),
                ("oversized", b"GET / HTTP/1.1\r\nX-Large: "+b"a"*16384+b"\r\n\r\n"),
            ):
                with socket.create_connection(("127.0.0.1",port),timeout=15) as rejected:
                    try:
                        rejected.sendall(request)
                        rejected.shutdown(socket.SHUT_WR)
                        assert rejected.recv(1)==b""
                    except ConnectionResetError:
                        pass
                assert not select.select([master],[],[],.1)[0], "Rejected request reached serial relay"
                assert proc.poll() is None, "Proxy exited after rejected request"
                print(f"PROXY_REJECT_PASS case={label}",flush=True)
        thread=threading.Thread(target=serial,daemon=True)
        thread.start()
        with socket.create_connection(("127.0.0.1",port),timeout=15) as client:
            client.sendall(b"GET / HTTP/1.1\r\nHost: localhost\r\nUser-Agent: Chromium-test\r\nCookie: lab-only=never-forward\r\nAccept: */*\r\nAccept-Encoding: gzip\r\nConnection: keep-alive\r\n\r\n")
            if delayed:
                time.sleep(.2)
            try:
                while True:
                    chunk=client.recv(65536)
                    if not chunk:
                        end="fin"
                        break
                    data.extend(chunk)
            except ConnectionResetError:
                end="rst"
            except TimeoutError:
                end="timeout"
        thread.join(timeout=3)
        complete=bytes(data)==response and not error and not thread.is_alive()
        print(f"PROXY_COMPLETION variant={variant} encoding={encoding} bytes={n} delayed={int(delayed)} received={len(data)} expected={len(response)} complete={int(complete)} end={end} serial_errors={len(error)}",flush=True)
        return complete,end
    finally:
        proc.terminate()
        proc.wait(timeout=3)
        os.close(slave)
        os.close(master)

def main():
    with tempfile.TemporaryDirectory() as tmp:
        root=pathlib.Path(tmp)
        for variant in ("production",):
            for encoding,n,delayed in (("identity",4096,False),("gzip",49270,False),("identity",1024*1024,True),("gzip",2*1024*1024-8192,True)):
                complete,end=scenario(root,variant,encoding,n,delayed)
                assert complete and end=='fin', 'Guest proxy must deliver every byte and close gracefully'

if __name__=="__main__":
    main()
