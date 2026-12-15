#!/usr/bin/env python3
"""Compare exact guest proxy TCP completion with bounded header draining.
Disposable host-only lab: substitutes the virtio TTY with a PTY and uses loopback.
No production changes, no WordPress data or external requests.
"""
import gzip
import json
import os
import pathlib
import pty
import random
import socket
import struct
import subprocess
import tempfile
import threading
import time

SOURCE = pathlib.Path("scripts/qemu-guest-serial-http-proxy.c").read_text()
DRAIN = r"""
static int discard_headers(int client) {
    unsigned int length=0;
    int previous='\n';
    unsigned int line_length=0;
    while(length++<16384) {
        unsigned char c;
        ssize_t n=recv(client,&c,1,0);
        if(n<0 && errno==EINTR) continue;
        if(n!=1) return 0;
        if(c=='\n') {
            if(line_length==1 && previous=='\r') return 1;
            line_length=0;
        } else ++line_length;
        previous=c;
    }
    return 0;
}
"""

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
    if variant == "drain":
        anchor = "int main(void) {"
        assert source.count(anchor)==1
        source = source.replace(anchor, DRAIN+anchor)
        anchor = "uint32_t req_len = htonl((uint32_t)n);"
        assert source.count(anchor)==1
        source = source.replace(anchor, "if (!discard_headers(client)) { close(client); continue; }\n        "+anchor)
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
        thread=threading.Thread(target=serial,daemon=True)
        thread.start()
        with socket.create_connection(("127.0.0.1",port),timeout=15) as client:
            client.sendall(b"GET / HTTP/1.1\r\nHost: localhost\r\nUser-Agent: Chromium-test\r\nAccept: */*\r\nAccept-Encoding: gzip\r\nConnection: keep-alive\r\n\r\n")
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
        complete=bytes(data)==response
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
        for variant in ("original","drain"):
            for encoding,n,delayed in (("identity",4096,False),("gzip",49270,False),("identity",1024*1024,True),("gzip",2*1024*1024-8192,True)):
                scenario(root,variant,encoding,n,delayed)

if __name__=="__main__":
    main()
