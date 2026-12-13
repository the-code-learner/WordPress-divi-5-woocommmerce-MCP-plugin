// Fixed-destination guestfwd helper; production listeners enforce an
// additional per-render secret handshake that never reaches the guest.
//
// One helper process is spawned by QEMU for EACH guest TCP connection via
// "guestfwd=...-cmd:<absolute trusted helper>". It connects only to a
// localhost TCP listener whose decimal port comes from the test harness.
// No DNS, remote URL, shell, arbitrary command or guest-supplied destination.
//
// Copy at most 4MiB in each direction and exit within 20 seconds.
#define _GNU_SOURCE
#include <arpa/inet.h>
#include <errno.h>
#include <fcntl.h>
#include <poll.h>
#include <signal.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/un.h>
#include <unistd.h>

static int write_all(int fd, const unsigned char *data, size_t count) {
    size_t i = 0;
    while (i < count) {
        ssize_t n = write(fd, data+i, count-i);
        if (n < 0 && errno == EINTR) continue;
        if (n <= 0) return 0;
        i += (size_t)n;
    }
    return 1;
}

int main(void) {
    signal(SIGPIPE, SIG_IGN);
    alarm(20);
    // Production: PHP creates a per-capture, owner-only AF_UNIX listener.
    // Avoid host TCP loopback, which is denied even for PHP on Hostinger.
    // The pinned guest IP and the authenticated HTTP prelude are unchanged.
    // Legacy CI research fixtures may still supply a numeric TCP port.
    const char *unixpath = getenv("QEMU_GUESTFWD_HOST_UNIX");
    struct sockaddr_storage destination;
    memset(&destination, 0, sizeof(destination));
    socklen_t dest_len = 0;
    int family = AF_UNIX;
    if (unixpath && *unixpath) {
        struct sockaddr_un addr;
        memset(&addr, 0, sizeof(addr));
        size_t n = strlen(unixpath);
        if (n < 2 || n >= sizeof(addr.sun_path) ||
            unixpath[0] != '/' || strstr(unixpath, "..") ||
            strchr(unixpath, '\n') || strchr(unixpath, '\r')) return 35;
        addr.sun_family = AF_UNIX;
        memcpy(addr.sun_path, unixpath, n + 1);
        memcpy(&destination, &addr, sizeof(addr));
        dest_len = (socklen_t)sizeof(addr);
        // Fixed private marker for QEMU guestfwd helper *invocation*.
        // Never create a URL-, host-, or guest-controlled output file.
        // The socket lives in the request-scoped 0700 directory created
        // by trusted PHP. Marker is 0600 and deleted on relay close.
        // No marker for the legacy TCP-only CI fixture.
        const char *slash = strrchr(unixpath, '/');
        if (slash) {
            size_t prefix = (size_t)(slash - unixpath) + 1U;
            char marker[sizeof(addr.sun_path)];
            const char name[] = "spawned";
            if (prefix + sizeof(name) <= sizeof(marker)) {
                memcpy(marker, unixpath, prefix);
                memcpy(marker + prefix, name, sizeof(name));
                int fd = open(marker, O_WRONLY | O_CREAT | O_EXCL | O_CLOEXEC | O_NOFOLLOW, 0600);
                if (fd >= 0) close(fd);
            }
        }
    } else {
        const char *portstr = getenv("QEMU_GUESTFWD_HOST_PORT");
        if (!portstr || !*portstr || strlen(portstr) > 5) return 20;
        char *end = NULL;
        errno = 0;
        long port = strtol(portstr, &end, 10);
        if (errno || !end || *end != '\0' || port < 1024 || port > 65535) return 21;
        struct sockaddr_in addr;
        memset(&addr, 0, sizeof(addr));
        addr.sin_family = AF_INET;
        addr.sin_port = htons((unsigned short)port);
        if (inet_pton(AF_INET, "127.0.0.1", &addr.sin_addr) != 1) return 22;
        memcpy(&destination, &addr, sizeof(addr));
        dest_len = (socklen_t)sizeof(addr);
        family = AF_INET;
    }
    int sock = socket(family, SOCK_STREAM | SOCK_CLOEXEC, 0);
    if (sock < 0) {
        if (errno == EPERM || errno == EACCES) return 33;
        if (errno == EMFILE || errno == ENFILE ||
            errno == ENOMEM || errno == ENOBUFS) return 34;
        return 23;
    }
    if (connect(sock, (struct sockaddr *)&destination, dest_len) < 0) {
        int code = 24;
        if (errno == ECONNREFUSED) code = 28;
        else if (errno == EPERM || errno == EACCES) code = 29;
        else if (errno == ENETUNREACH || errno == EHOSTUNREACH) code = 30;
        else if (errno == EMFILE || errno == ENFILE ||
                 errno == ENOMEM || errno == ENOBUFS) code = 31;
        else if (errno == EADDRNOTAVAIL) code = 32;
        close(sock);
        return code;
    }

    // Optional research mode: legacy synthetic fixture server has no auth.
    // Production MUST set a cryptographically random 64-hex relay secret.
    // The helper attaches it before forwarding any guest bytes, so Chromium
    // never knows it and other local processes cannot steal preview content.
    const char *auth=getenv("QEMU_GUESTFWD_AUTH");
    if (auth && *auth) {
        if (strlen(auth) != 64) { close(sock); return 25; }
        for (size_t i=0;i<64;i++)
            if (!((auth[i]>='0'&&auth[i]<='9')||(auth[i]>='a'&&auth[i]<='f'))) {
                close(sock); return 26;
            }
        const char prefix[]="MCP-RELAY-AUTH ";
        if (!write_all(sock,(const unsigned char*)prefix,sizeof(prefix)-1) ||
            !write_all(sock,(const unsigned char*)auth,64) ||
            !write_all(sock,(const unsigned char*)"\r\n",2)) {
            close(sock); return 27;
        }
    }

    struct pollfd p[2] = {{0,POLLIN,0},{sock,POLLIN,0}};
    size_t guest_to_host=0, host_to_guest=0;
    int guest_open=1, host_open=1;
    unsigned char buf[8192];
    for (unsigned int ticks=0; ticks<300 && (guest_open || host_open); ticks++) {
        p[0].fd = guest_open ? 0 : -1;
        p[1].fd = host_open ? sock : -1;
        p[0].revents=0; p[1].revents=0;
        int n=poll(p,2,70);
        if (n<0 && errno==EINTR) continue;
        if (n<0) break;
        if (n==0) continue;
        if (guest_open && (p[0].revents & (POLLIN|POLLERR|POLLHUP))) {
            ssize_t received=read(0,buf,sizeof(buf));
            if (received>0 && guest_to_host+(size_t)received <= 4194304ULL) {
                if (!write_all(sock,buf,(size_t)received)) break;
                guest_to_host+=(size_t)received;
            } else {
                guest_open=0;
                shutdown(sock,SHUT_WR);
            }
        }
        if (host_open && (p[1].revents & (POLLIN|POLLERR|POLLHUP))) {
            ssize_t received=read(sock,buf,sizeof(buf));
            if (received>0 && host_to_guest+(size_t)received <= 4194304ULL) {
                if (!write_all(1,buf,(size_t)received)) break;
                host_to_guest+=(size_t)received;
            } else {
                host_open=0;
            }
        }
        if (!host_open) break;
    }
    close(sock);
    return 0;
}
