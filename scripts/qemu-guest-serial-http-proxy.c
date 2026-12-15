/*
 * Guest-only HTTP-to-virtio-serial bridge for restricted Chromium captures.
 *
 * The guest has NO virtio-net adapter and NO host TCP connection. Chromium
 * connects to 10.0.2.100:8080 on the guest's loopback interface. Each
 * bounded request line is carried over one virtio-serial port as:
 *     BE32 request_len | request_line
 * and PHP responds with:
 *     BE32 response_len | HTTP/1.1 response
 * No cookies/headers/bodies, private URLs or authentication credentials are
 * transferred from Chromium. Host PHP retains its original same-origin
 * allowlist and authenticated WordPress preview access.
 */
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
#include <sys/types.h>
#include <sys/time.h>
#include <time.h>
#include <termios.h>
#include <unistd.h>

#define REQUEST_MAX 2048U
#define RESPONSE_MAX 2105344U
#define MAX_REQUESTS 128U
#define PORT_PATH "/dev/hvc0"

static int rw_exact(int fd, void *data, size_t count, int writing) {
    unsigned char *p = (unsigned char *)data;
    while (count != 0) {
        struct pollfd item;
        item.fd = fd;
        item.events = writing ? POLLOUT : POLLIN;
        item.revents = 0;
        int ready = poll(&item, 1, 12000);
        if (ready <= 0) return 0;
        ssize_t n = writing ? write(fd, p, count) : read(fd, p, count);
        if (n < 0 && errno == EINTR) continue;
        if (n <= 0) return 0;
        p += (size_t)n;
        count -= (size_t)n;
    }
    return 1;
}

static int read_request_line(int client, char *line, size_t limit) {
    size_t i = 0;
    while (i + 1 < limit) {
        unsigned char c;
        ssize_t n = recv(client, &c, 1, 0);
        if (n < 0 && errno == EINTR) continue;
        if (n != 1) return -1;
        if (c == '\n') {
            if (i > 0 && line[i-1] == '\r') --i;
            line[i] = '\0';
            return (int)i;
        }
        if (c == 0 || (c < 0x20 && c != '\r')) return -1;
        line[i++] = (char)c;
    }
    return -1;
}

/* Discard only headers, never forward them. Enforce an absolute monotonic
 * deadline and byte cap even if the client trickles individual bytes. */
static int discard_headers(int client) {
    struct timespec start, now;
    if (clock_gettime(CLOCK_MONOTONIC, &start)) return 0;
    unsigned int length=0, line_length=0;
    int previous='\n';
    while (length < 16384U) {
        if (clock_gettime(CLOCK_MONOTONIC, &now)) return 0;
        int64_t elapsed=(int64_t)(now.tv_sec-start.tv_sec)*1000+
            (now.tv_nsec-start.tv_nsec)/1000000;
        if (elapsed < 0 || elapsed >= 12000) return 0;
        struct pollfd item={client,POLLIN,0};
        int ready=poll(&item,1,(int)(12000-elapsed));
        if (ready<0 && errno==EINTR) continue;
        if (ready<=0) return 0;
        unsigned char c;
        ssize_t n=recv(client,&c,1,MSG_DONTWAIT);
        if(n<0 && (errno==EINTR || errno==EAGAIN || errno==EWOULDBLOCK)) continue;
        if(n!=1) return 0;
        ++length;
        if(c=='\n') {
            if(line_length==1 && previous=='\r') return 1;
            line_length=0;
        } else ++line_length;
        previous=c;
    }
    return 0;
}

int main(void) {
    signal(SIGPIPE, SIG_IGN);
    int serial = -1;
    for (unsigned int attempt = 0; attempt < 50; attempt++) {
        serial = open(PORT_PATH, O_RDWR | O_CLOEXEC);
        if (serial >= 0) break;
        usleep(100000);
    }
    if (serial < 0) return 41;

    // virtconsole presents a Linux TTY. The default canonical/echo mode
    // corrupts arbitrary BE32 HTTP response frames by echoing payload bytes
    // back to PHP and translating CR/LF. Raw mode is REQUIRED for binary
    // framing and prevents a returned HTTP body from becoming a fake request.
    struct termios original;
    if (tcgetattr(serial, &original) != 0) {
        close(serial);
        return 44;
    }
    struct termios binary = original;
    cfmakeraw(&binary);
    binary.c_cc[VMIN] = 1;
    binary.c_cc[VTIME] = 0;
    if (tcsetattr(serial, TCSANOW, &binary) != 0) {
        close(serial);
        return 45;
    }

    int listener = socket(AF_INET, SOCK_STREAM | SOCK_CLOEXEC, 0);
    if (listener < 0) { close(serial); return 42; }
    int reuse = 1;
    (void)setsockopt(listener, SOL_SOCKET, SO_REUSEADDR, &reuse, sizeof(reuse));
    struct sockaddr_in local;
    memset(&local, 0, sizeof(local));
    local.sin_family = AF_INET;
    local.sin_port = htons(8080);
    if (inet_pton(AF_INET, "10.0.2.100", &local.sin_addr) != 1 ||
        bind(listener, (struct sockaddr *)&local, sizeof(local)) != 0 ||
        listen(listener, 32) != 0) {
        close(listener); close(serial); return 43;
    }

    /* Readiness is checked by guest init via a fixed, private /tmp marker. */
    int ready = open("/tmp/mcp-serial-listener-ready",
                     O_WRONLY | O_CREAT | O_EXCL | O_CLOEXEC, 0600);
    if (ready >= 0) close(ready);

    for (unsigned int count = 0; count < MAX_REQUESTS; count++) {
        struct pollfd pending = {listener, POLLIN, 0};
        if (poll(&pending, 1, 120000) <= 0) break;
        int client = accept4(listener, NULL, NULL, SOCK_CLOEXEC);
        if (client < 0) continue;
        struct timeval timeout = {12, 0};
        (void)setsockopt(client, SOL_SOCKET, SO_RCVTIMEO, &timeout, sizeof(timeout));
        (void)setsockopt(client, SOL_SOCKET, SO_SNDTIMEO, &timeout, sizeof(timeout));
        char line[REQUEST_MAX + 1];
        int n = read_request_line(client, line, sizeof(line));
        if (n <= 0 || n > (int)REQUEST_MAX) { close(client); continue; }
        if (!discard_headers(client)) { close(client); continue; }
        uint32_t req_len = htonl((uint32_t)n);
        if (!rw_exact(serial, &req_len, 4, 1) ||
            !rw_exact(serial, line, (size_t)n, 1)) {
            close(client); break;
        }
        uint32_t size_be;
        if (!rw_exact(serial, &size_be, 4, 0)) { close(client); break; }
        uint32_t size = ntohl(size_be);
        if (size == 0 || size > RESPONSE_MAX) { close(client); break; }
        unsigned char buffer[8192];
        int client_ok = 1;
        while (size != 0) {
            size_t chunk = size > sizeof(buffer) ? sizeof(buffer) : size;
            if (!rw_exact(serial, buffer, chunk, 0)) { client_ok = 0; break; }
            if (client_ok && !rw_exact(client, buffer, chunk, 1)) {
                /* Continue draining framed serial response to stay in sync. */
                client_ok = 0;
            }
            size -= (uint32_t)chunk;
        }
        close(client);
        if (size != 0) break;
    }
    close(listener);
    (void)tcsetattr(serial, TCSANOW, &original);
    close(serial);
    return 0;
}
