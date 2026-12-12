// Static diagnostic TCP client: tests three sequential connections through
// one restricted guestfwd endpoint and one unforwarded address.
#define _GNU_SOURCE
#include <arpa/inet.h>
#include <errno.h>
#include <fcntl.h>
#include <poll.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <unistd.h>

static int connect_bounded(const char *ip, int port, int timeout_ms) {
    struct sockaddr_in addr;
    memset(&addr, 0, sizeof(addr));
    addr.sin_family = AF_INET;
    addr.sin_port = htons((unsigned short)port);
    if (inet_pton(AF_INET, ip, &addr.sin_addr) != 1) return -1;
    int fd = socket(AF_INET, SOCK_STREAM | SOCK_CLOEXEC, 0);
    if (fd < 0) return -1;
    if (fcntl(fd, F_SETFL, O_NONBLOCK) < 0) { close(fd); return -1; }
    int rc = connect(fd, (struct sockaddr *)&addr, sizeof(addr));
    if (rc < 0 && errno != EINPROGRESS) { close(fd); return -1; }
    if (rc < 0) {
        struct pollfd p = {fd, POLLOUT, 0};
        if (poll(&p, 1, timeout_ms) <= 0) { close(fd); return -1; }
        int err = 0;
        socklen_t len = sizeof(err);
        if (getsockopt(fd, SOL_SOCKET, SO_ERROR, &err, &len) < 0 || err != 0) {
            close(fd); return -1;
        }
    }
    return fd;
}

static int request(const char *path, const char *expected, const char *ok) {
    int fd = connect_bounded("10.0.2.100", 8080, 4000);
    if (fd < 0) {
        puts("GUEST_C_ALLOWED_CONNECT_FAILED");
        return 0;
    }
    char req[200];
    int req_len = snprintf(req, sizeof(req),
       "GET %s HTTP/1.0\r\nHost: allowed.local\r\nConnection: close\r\n\r\n", path);
    if (req_len < 1 || (size_t)req_len >= sizeof(req)) {
        close(fd);
        return 0;
    }
    int success = 0;
    if (send(fd, req, (size_t)req_len, MSG_NOSIGNAL) == (ssize_t)req_len) {
        char response[8193];
        size_t total = 0;
        struct pollfd p = {fd, POLLIN, 0};
        while (total < sizeof(response)-1 && poll(&p, 1, 2000) > 0) {
            ssize_t n = recv(fd, response+total, sizeof(response)-1-total, 0);
            if (n <= 0) break;
            total += (size_t)n;
        }
        response[total] = 0;
        if (strstr(response, "200 OK") && strstr(response, expected)) {
            puts(ok);
            success = 1;
        }
    }
    close(fd);
    if (!success) puts("GUEST_C_ALLOWED_HTTP_FAILED");
    return success;
}

int main(void) {
    setvbuf(stdout, NULL, _IONBF, 0);
    int ok = 0;
    ok += request("/", "MCP", "GUEST_C_HTML_HTTP_PASS");
    ok += request("/fixture.css", "rgb(0,160,80)", "GUEST_C_CSS_HTTP_PASS");
    ok += request("/fixture.js", "data-ready", "GUEST_C_JS_HTTP_PASS");
    if (ok == 3) puts("GUEST_C_THREE_SEQUENTIAL_REQUESTS_OK");
    int blocked = connect_bounded("10.0.2.101", 8080, 1800);
    if (blocked < 0) {
        puts("GUEST_C_NON_FORWARDED_BLOCKED");
    } else {
        puts("GUEST_C_NON_FORWARDED_CONNECTED_UNEXPECTEDLY");
        close(blocked);
    }
    puts("GUEST_C_NETWORK_PROBE_DONE");
    return 0;
}
