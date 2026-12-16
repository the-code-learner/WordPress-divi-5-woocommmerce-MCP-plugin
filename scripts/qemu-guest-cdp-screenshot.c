/*
 * Minimal guest-local Chrome DevTools Protocol PNG capture.
 * No browser hostname, auth token, host socket, curl or third-party library.
 * CDP connects ONLY to 127.0.0.1:9222 inside the isolated QEMU guest;
 * WordPress content is still fetched solely through the existing guest
 * 10.0.2.100:8080 -> virtio-serial -> authorized host PHP relay.
 *
 * The short-lived CDP client explicitly asks Page.captureScreenshot after a
 * bounded rendering window instead of waiting for headless shell's
 * --screenshot navigation / virtual time budget to finish all requests.
 */
#define _GNU_SOURCE
#include <arpa/inet.h>
#include <errno.h>
#include <fcntl.h>
#include <netinet/in.h>
#include <poll.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/stat.h>
#ifdef MCP_CAPTURE_SHM_PROBE
#include <sys/vfs.h>
#endif
#include <sys/time.h>
#include <time.h>
#include <unistd.h>

#define MAX_HTTP 65536U
#define MAX_CDP 36704256U
#define MAX_PNG 26214400U
#define MAX_PAGE_HEIGHT 30000U
#define MAX_PAGE_PIXELS 100000000ULL
#define LOCAL_PORT 9222
#ifndef SCREENSHOT
#define SCREENSHOT "/tmp/mcp-image.png"
#endif
#ifndef MCP_CAPTURE_ACK_SECONDS
#define MCP_CAPTURE_ACK_SECONDS 24U
#endif
#ifndef MCP_CAPTURE_OPTIMIZE_FOR_SPEED
#define MCP_CAPTURE_OPTIMIZE_FOR_SPEED "false"
#endif

/* Fixed error classification only; no page content, CDP frames or secrets. */
static int last_receive_failure = 0;

static int exact_read(int fd, void *out, size_t count) {
    unsigned char *p = out;
    while (count) {
        ssize_t n = recv(fd, p, count, 0);
        if (n <= 0) {
            if (n < 0 && errno == EINTR) continue;
            last_receive_failure = n == 0 ? 2 :
                (errno == EAGAIN || errno == EWOULDBLOCK) ? 1 : 3;
            return -1;
        }
        p += (size_t)n;
        count -= (size_t)n;
    }
    return 0;
}

static int exact_send(int fd, const void *buf, size_t count) {
    const unsigned char *p = buf;
    while (count) {
        ssize_t n = send(fd, p, count, MSG_NOSIGNAL);
        if (n <= 0) {
            if (n < 0 && errno == EINTR) continue;
            return -1;
        }
        p += (size_t)n;
        count -= (size_t)n;
    }
    return 0;
}

static int chrome_connect(void) {
    int fd = socket(AF_INET, SOCK_STREAM, 0);
    if (fd < 0) return -1;
    struct sockaddr_in addr;
    memset(&addr, 0, sizeof(addr));
    addr.sin_family = AF_INET;
    addr.sin_port = htons(LOCAL_PORT);
    addr.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
    struct timeval tv = { .tv_sec = 24, .tv_usec = 0 };
    if (setsockopt(fd, SOL_SOCKET, SO_RCVTIMEO, &tv, sizeof(tv)) ||
        setsockopt(fd, SOL_SOCKET, SO_SNDTIMEO, &tv, sizeof(tv)) ||
        connect(fd, (const struct sockaddr *)&addr, sizeof(addr))) {
        close(fd);
        return -1;
    }
    return fd;
}

static int http_browser_page_path(char *path, size_t capacity) {
    /* Chromium may need a little TCG time before opening its CDP port. */
    for (unsigned int attempt = 0; attempt < 150; ++attempt) {
        int fd = chrome_connect();
        if (fd < 0) {
            usleep(200000);
            continue;
        }
        const char request[] =
            "GET /json/list HTTP/1.1\r\nHost: 127.0.0.1:9222\r\n"
            "Connection: close\r\n\r\n";
        if (exact_send(fd, request, sizeof(request) - 1)) {
            close(fd);
            usleep(200000);
            continue;
        }
        char *buf = calloc(1, MAX_HTTP + 1U);
        if (!buf) { close(fd); return -1; }
        size_t used = 0;
        while (used < MAX_HTTP) {
            ssize_t n = recv(fd, buf + used, MAX_HTTP - used, 0);
            if (n <= 0) break;
            used += (size_t)n;
            buf[used] = '\0';
            if (strstr(buf, "webSocketDebuggerUrl") &&
                strstr(buf, "/devtools/page/")) break;
        }
        close(fd);
        char *key = strstr(buf, "\"webSocketDebuggerUrl\"");
        char *start = key ? strstr(key, "/devtools/page/") : NULL;
        if (start) {
            char *end = strchr(start, '"');
            size_t len = end ? (size_t)(end - start) : 0;
            if (len >= sizeof("/devtools/page/") && len < capacity) {
                size_t i;
                for (i = 0; i < len; ++i) {
                    char c = start[i];
                    if (!((c >= 'a' && c <= 'z') ||
                          (c >= 'A' && c <= 'Z') ||
                          (c >= '0' && c <= '9') ||
                          c == '-' || c == '_' || c == '/')) break;
                }
                if (i == len) {
                    memcpy(path, start, len);
                    path[len] = '\0';
                    free(buf);
                    return 0;
                }
            }
        }
        free(buf);
        usleep(200000);
    }
    return -1;
}

static int read_http_upgrade(int fd) {
    char headers[4096] = {0};
    size_t n = 0;
    while (n + 1 < sizeof(headers)) {
        char c;
        if (exact_read(fd, &c, 1)) return -1;
        headers[n++] = c;
        headers[n] = '\0';
        if (n >= 4 && !strcmp(headers + n - 4, "\r\n\r\n")) break;
    }
    if (!strstr(headers, " 101 ") ||
        (!strstr(headers, "Upgrade: websocket") &&
         !strstr(headers, "Upgrade: WebSocket"))) return -1;
    return 0;
}

static int websocket_connect(const char *path) {
    int fd = chrome_connect();
    if (fd < 0) return -1;
    char headers[650];
    int n = snprintf(headers, sizeof(headers),
        "GET %s HTTP/1.1\r\n"
        "Host: 127.0.0.1:9222\r\n"
        "Upgrade: websocket\r\nConnection: Upgrade\r\n"
        "Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n"
        "Sec-WebSocket-Version: 13\r\n\r\n", path);
    if (n <= 0 || (size_t)n >= sizeof(headers) ||
        exact_send(fd, headers, (size_t)n) || read_http_upgrade(fd)) {
        close(fd);
        return -1;
    }
    return fd;
}

static int random_mask(unsigned char mask[4]) {
    int fd = open("/dev/urandom", O_RDONLY | O_CLOEXEC);
    if (fd < 0) return -1;
    ssize_t n = read(fd, mask, 4);
    close(fd);
    return n == 4 ? 0 : -1;
}

static int ws_send(int fd, unsigned int opcode, const void *payload, size_t size) {
    if (size > 4096U) return -1;
    unsigned char header[8];
    size_t header_size;
    header[0] = (unsigned char)(0x80U | opcode);
    if (size < 126U) {
        header[1] = (unsigned char)(0x80U | size);
        header_size = 2;
    } else {
        header[1] = 0xfe;
        header[2] = (unsigned char)(size >> 8);
        header[3] = (unsigned char)size;
        header_size = 4;
    }
    unsigned char mask[4];
    if (random_mask(mask)) return -1;
    memcpy(header + header_size, mask, 4);
    header_size += 4;
    unsigned char *encoded = malloc(size + 1U);
    if (!encoded) return -1;
    const unsigned char *plain = payload;
    for (size_t i = 0; i < size; i++) encoded[i] = plain[i] ^ mask[i % 4];
    int result = exact_send(fd, header, header_size) ||
                 exact_send(fd, encoded, size);
    free(encoded);
    return result ? -1 : 0;
}

static int command(int fd, const char *json) {
    return ws_send(fd, 1, json, strlen(json));
}

static int ws_next_message(int fd, char **output, size_t *out_size) {
    char *message = NULL;
    size_t used = 0;
    for (unsigned int fragments = 0; fragments < 64; fragments++) {
        unsigned char header[2];
        if (exact_read(fd, header, 2)) goto fail;
        unsigned int opcode = header[0] & 15U;
        uint64_t length = header[1] & 127U;
        if (length == 126U) {
            unsigned char b[2];
            if (exact_read(fd, b, 2)) goto fail;
            length = ((uint64_t)b[0] << 8) | b[1];
        } else if (length == 127U) {
            unsigned char b[8];
            if (exact_read(fd, b, 8)) goto fail;
            length = 0;
            for (int i = 0; i < 8; i++) length = (length << 8) | b[i];
        }
        /* DevTools WS server frames are never client-masked. */
        if ((header[1] & 0x80U) || length > MAX_CDP ||
            length > MAX_CDP - used) goto fail;
        if (opcode == 8U) goto fail;
        if (opcode == 9U) {
            if (length > 125U) goto fail;
            char ping[125];
            if (exact_read(fd, ping, (size_t)length) ||
                ws_send(fd, 10, ping, (size_t)length)) goto fail;
            continue;
        }
        if (opcode == 10U) {
            if (length > 125U) goto fail;
            unsigned char scratch[125];
            if (exact_read(fd, scratch, (size_t)length)) goto fail;
            continue;
        }
        if (opcode != 1U && opcode != 0U) goto fail;
        char *grown = realloc(message, used + (size_t)length + 1U);
        if (!grown) goto fail;
        message = grown;
        if (exact_read(fd, message + used, (size_t)length)) goto fail;
        used += (size_t)length;
        message[used] = '\0';
        if (header[0] & 0x80U) {
            *output = message;
            *out_size = used;
            return 0;
        }
    }
fail:
    free(message);
    return -1;
}

/* CDP notifications may contain nested ids, errors or strings that look
 * like JSON fields. Match only a genuine top-level object key. */
static const char *skip_space(const char *p) {
    while (*p == ' ' || *p == '\t' || *p == '\r' || *p == '\n') ++p;
    return p;
}

static const char *top_level_field(const char *json, const char *key) {
    const char *p = skip_space(json);
    if (*p != '{') return NULL;
    unsigned int depth = 1;
    const size_t key_len = strlen(key);
    for (++p; *p; ++p) {
        if (*p == '"') {
            const char *start = ++p;
            while (*p && *p != '"') {
                if (*p == '\\') {
                    if (!p[1]) return NULL;
                    ++p;
                }
                ++p;
            }
            if (!*p) return NULL;
            const char *after = skip_space(p + 1);
            if (depth == 1 && *after == ':' &&
                (size_t)(p - start) == key_len && !memcmp(start, key, key_len))
                return skip_space(after + 1);
        } else if (*p == '{' || *p == '[') {
            ++depth;
        } else if (*p == '}' || *p == ']') {
            if (--depth == 0) break;
        }
    }
    return NULL;
}

static int response_id(const char *json, int expected) {
    const char *id = top_level_field(json, "id");
    if (!id || *id < '0' || *id > '9') return 0;
    char *end = NULL;
    errno = 0;
    long value = strtol(id, &end, 10);
    if (errno || end == id || value != expected) return 0;
    end = (char *)skip_space(end);
    return *end == ',' || *end == '}';
}

static int value64(char c) {
    if (c >= 'A' && c <= 'Z') return c - 'A';
    if (c >= 'a' && c <= 'z') return c - 'a' + 26;
    if (c >= '0' && c <= '9') return c - '0' + 52;
    if (c == '+') return 62;
    if (c == '/') return 63;
    return -1;
}


/* Parse only the numeric CSS document height reported by the owned CDP tab.
 * No evaluate/javascript or arbitrary document-origin output is needed. */
static int measured_page_height(const char *layout, unsigned int width,
                                unsigned int viewport, unsigned int cap, unsigned int start_y,
                                unsigned int *out, int *truncated) {
    const char *key = strstr(layout, "\"cssContentSize\"");
    if (!key) return -1;
    const char *start = strchr(key, '{');
    const char *finish = start ? strchr(start, '}') : NULL;
    if (!finish || finish - start > 2048) return -1;
    const char *field = strstr(start, "\"height\"");
    if (!field || field >= finish) return -1;
    field = strchr(field, ':');
    if (!field || field >= finish) return -1;
    ++field;
    errno = 0;
    char *tail = NULL;
    double raw = strtod(field, &tail);
    if (errno || !tail || tail == field || tail > finish ||
        !(raw >= 0.0) || raw > 1.0e15 || (cap && cap != 6000U)) return -1;
    if ((double)start_y > raw) return -1;
    raw -= (double)start_y;
    *truncated = cap && raw > (double)cap;
    if (*truncated) raw = (double)cap;
    if (raw > (double)MAX_PAGE_HEIGHT) return -1;
    unsigned int h = (unsigned int)raw;
    if ((double)h < raw) ++h;
    if (h < viewport) h = viewport;
    if ((cap && h > cap) || h > MAX_PAGE_HEIGHT ||
        (uint64_t)h * (uint64_t)width > MAX_PAGE_PIXELS) return -1;
    *out = h;
    return 0;
}

static int decode_png(const char *encoded, size_t n, unsigned int width,
                      unsigned int height) {
    if (!n || n % 4 || n > MAX_CDP) return -1;
    unsigned char *png = malloc(MAX_PNG);
    if (!png) return -1;
    size_t used = 0;
    for (size_t i = 0; i < n; i += 4) {
        int a = value64(encoded[i]), b = value64(encoded[i+1]);
        int c = encoded[i+2] == '=' ? 0 : value64(encoded[i+2]);
        int d = encoded[i+3] == '=' ? 0 : value64(encoded[i+3]);
        if (a < 0 || b < 0 || c < 0 || d < 0 ||
            (encoded[i+2] == '=' && encoded[i+3] != '=') ||
            (i + 4 < n && (encoded[i+2] == '=' || encoded[i+3] == '='))) {
            free(png); return -1;
        }
        int count = 3 - (encoded[i+2] == '=') - (encoded[i+3] == '=');
        if (used + (size_t)count > MAX_PNG) { free(png); return -1; }
        unsigned int v = ((unsigned int)a << 18) | ((unsigned int)b << 12) |
                         ((unsigned int)c << 6) | (unsigned int)d;
        png[used++] = (unsigned char)(v >> 16);
        if (count > 1) png[used++] = (unsigned char)(v >> 8);
        if (count > 2) png[used++] = (unsigned char)v;
    }
    static const unsigned char signature[8] = {137,80,78,71,13,10,26,10};
    if (used < 33 || memcmp(png, signature, 8) ||
        memcmp(png + 12, "IHDR", 4) ||
        ((uint32_t)png[16] << 24 | (uint32_t)png[17] << 16 |
         (uint32_t)png[18] << 8 | png[19]) != width ||
        ((uint32_t)png[20] << 24 | (uint32_t)png[21] << 16 |
         (uint32_t)png[22] << 8 | png[23]) != height) {
        free(png); return -1;
    }
    int fd = open(SCREENSHOT, O_WRONLY | O_CREAT | O_EXCL | O_NOFOLLOW, 0600);
    if (fd < 0) { free(png); return -1; }
    size_t offset = 0;
    while (offset < used) {
        ssize_t count = write(fd, png + offset, used - offset);
        if (count <= 0) break;
        offset += (size_t)count;
    }
    int ok = offset == used && fsync(fd) == 0;
    close(fd);
    if (!ok) unlink(SCREENSHOT);
    free(png);
    return ok ? 0 : -1;
}


/* Continuous command-response flow: never leave page event frames unread. */
static uint64_t monotonic_millis(void) {
    struct timespec ts;
    if (clock_gettime(CLOCK_MONOTONIC, &ts)) return 0;
    return (uint64_t)ts.tv_sec * 1000U + (uint64_t)ts.tv_nsec / 1000000U;
}

static void receive_failure(void) {
    const char *classification = last_receive_failure == 1
        ? "MCP_CDP_ERROR_READ_TIMEOUT"
        : last_receive_failure == 2 ? "MCP_CDP_ERROR_PEER_CLOSED"
        : "MCP_CDP_ERROR_PROTOCOL";
    fprintf(stderr, "%s\n", classification);
}

#ifdef MCP_CAPTURE_SCREENCAST
/* Fixed enum evidence only. Never log document URLs, frame IDs or event bodies.
 * Page-level DOM/load events are observations, not proof of correct pixels.
 * Root commit is matched to the one fixed guest origin. */
static void capture_marker(const char *marker);
static unsigned int page_evidence=0;
static int external_capture=0;
static char root_frame_id[129];
static char navigation_url[192]="http://10.0.2.100:8080/";
enum { DOC_NAV_ACK=1U, DOC_NAV_ERROR=2U, DOC_COMMIT=4U, DOC_DOM=8U,
       DOC_LOAD=16U, DOC_PAINT=32U, DOC_CONTENTFUL_PAINT=64U,
       DOC_LIFECYCLE_ACK=128U };
static int json_string_is(const char *value,const char *literal) {
    if(!value || *value!='"') return 0;
    size_t n=strlen(literal);
    return !strncmp(value+1,literal,n) && value[n+1]=='"';
}
/* Aggregate external network observations only. Events may contain private
 * strings: never copy URLs, request IDs, errors, or headers into diagnostics. */
enum { NET_REQUEST, NET_OTHER_ORIGIN, NET_FINISHED, NET_FAILED, NET_HTTP_ERROR,
       NET_SCRIPT_FAILED, NET_IMAGE_FAILED, NET_FONT_FAILED, NET_MEDIA_FAILED,
       NET_XHR_FAILED, NET_CANCELED, NET_COUNT };
static unsigned int net_counts[NET_COUNT], net_ack=0;
static void net_increment(unsigned int index) {
    if(net_counts[index]<4096U) ++net_counts[index];
}
static void observe_network_event(const char *method,const char *params) {
    if(!external_capture || !params) return;
    if(json_string_is(method,"Network.requestWillBeSent")) {
        net_increment(NET_REQUEST);
        const char *request=top_level_field(params,"request");
        const char *url=request?top_level_field(request,"url"):NULL;
        const char *guest="\"http://10.0.2.100:8080/";
        if(url && (!strncmp(url,"\"https://",9) || !strncmp(url,"\"http://",8)) &&
           strncmp(url,guest,strlen(guest))) net_increment(NET_OTHER_ORIGIN);
    } else if(json_string_is(method,"Network.loadingFinished")) {
        net_increment(NET_FINISHED);
    } else if(json_string_is(method,"Network.loadingFailed")) {
        net_increment(NET_FAILED);
        const char *type=top_level_field(params,"type");
        if(json_string_is(type,"Script")) net_increment(NET_SCRIPT_FAILED);
        else if(json_string_is(type,"Image")) net_increment(NET_IMAGE_FAILED);
        else if(json_string_is(type,"Font")) net_increment(NET_FONT_FAILED);
        else if(json_string_is(type,"Media")) net_increment(NET_MEDIA_FAILED);
        else if(json_string_is(type,"XHR") || json_string_is(type,"Fetch")) net_increment(NET_XHR_FAILED);
        const char *canceled=top_level_field(params,"canceled");
        if(canceled && !strncmp(canceled,"true",4)) net_increment(NET_CANCELED);
    } else if(json_string_is(method,"Network.responseReceived")) {
        const char *response=top_level_field(params,"response");
        const char *status=response?top_level_field(response,"status"):NULL;
        if(status && (status[0]=='4' || status[0]=='5') &&
           status[1]>='0' && status[1]<='9' && status[2]>='0' && status[2]<='9' &&
           (status[3]==',' || status[3]=='}' || status[3]=='.' || status[3]==' ')) net_increment(NET_HTTP_ERROR);
    }
}
static void emit_network_evidence(void) {
    if(!external_capture) return;
    char marker[320];
    int n=snprintf(marker,sizeof(marker),
        "GUEST_NETWORK_EVIDENCE ack=%u requests=%u other_origin=%u finished=%u failed=%u http_error=%u script_failed=%u image_failed=%u font_failed=%u media_failed=%u xhr_failed=%u canceled=%u\n",
        net_ack,net_counts[NET_REQUEST],net_counts[NET_OTHER_ORIGIN],net_counts[NET_FINISHED],
        net_counts[NET_FAILED],net_counts[NET_HTTP_ERROR],net_counts[NET_SCRIPT_FAILED],
        net_counts[NET_IMAGE_FAILED],net_counts[NET_FONT_FAILED],net_counts[NET_MEDIA_FAILED],
        net_counts[NET_XHR_FAILED],net_counts[NET_CANCELED]);
    if(n>0 && (size_t)n<sizeof(marker)) capture_marker(marker);
}
/* External-only Fetch interception. The browser has no direct network;
 * rewrite transport URLs without changing the page-visible request URL.
 * CDP identifiers and URLs are parsed as bounded JSON strings, never logged.
 * Only GET is carried to the host; PHP independently validates every target. */
static unsigned int fetch_command_seq=0;
static int fetch_token(const char *value,char *out,size_t cap,int id) {
    if(!value || *value!='"' || cap<2) return -1;
    size_t i=0;
    for(++value; *value && *value!='"'; ++value) {
        unsigned char c=(unsigned char)*value;
        if(i+1>=cap || c<0x21 || c>0x7e || c=='\\') return -1;
        if(id && !((c>='a'&&c<='z')||(c>='A'&&c<='Z')||
                   (c>='0'&&c<='9')||c=='-'||c=='_'||c=='.'||c==':')) return -1;
        out[i++]=(char)c;
    }
    if(*value!='"' || !i) return -1;
    out[i]=0;
    return 0;
}
static int fetch_transport_url(const char *url,char *out,size_t cap) {
    const char *guest="http://10.0.2.100:8080/";
    if(!strncmp(url,guest,strlen(guest))) return 0;
    const char *remote=NULL;
    if(!strncmp(url,"https://",8)) remote=url+8;
    else if(!strncmp(url,"http://",7)) remote=url+7; /* protocol-relative HTTPS sites */
    if(!remote || !*remote || strchr(remote,'#')) return -1;
    int n=snprintf(out,cap,"%s__mcp_public/https/%s",guest,remote);
    /* Existing serial protocol permits a maximum 2048-byte request line. */
    if(n<=0 || (size_t)n>=cap || strlen(remote)+64U>2048U) return -1;
    return 1;
}
static int process_fetch_event(int fd,const char *message) {
    if(!external_capture) return 0;
    const char *response=top_level_field(message,"id");
    if(response && *response>='0' && *response<='9') {
        long id=strtol(response,NULL,10);
        if(id>=10000 && id<14096 && top_level_field(message,"error")) return -1;
    }
    if(!json_string_is(top_level_field(message,"method"),"Fetch.requestPaused")) return 0;
    const char *params=top_level_field(message,"params");
    const char *request=params?top_level_field(params,"request"):NULL;
    char id[192],url[2048],target[2048],cmd[4096];
    if(!params || fetch_token(top_level_field(params,"requestId"),id,sizeof(id),1) ||
       fetch_command_seq>=4096U) return -1;
    int mode=-1;
    if(request && json_string_is(top_level_field(request,"method"),"GET") &&
       !fetch_token(top_level_field(request,"url"),url,sizeof(url),0))
        mode=fetch_transport_url(url,target,sizeof(target));
    unsigned int seq=10000U+fetch_command_seq++;
    int n;
    if(mode<0)
        n=snprintf(cmd,sizeof(cmd),"{\"id\":%u,\"method\":\"Fetch.failRequest\",\"params\":{\"requestId\":\"%s\",\"errorReason\":\"BlockedByClient\"}}",seq,id);
    else if(mode==0)
        n=snprintf(cmd,sizeof(cmd),"{\"id\":%u,\"method\":\"Fetch.continueRequest\",\"params\":{\"requestId\":\"%s\"}}",seq,id);
    else
        n=snprintf(cmd,sizeof(cmd),"{\"id\":%u,\"method\":\"Fetch.continueRequest\",\"params\":{\"requestId\":\"%s\",\"url\":\"%s\"}}",seq,id,target);
    return n<=0 || (size_t)n>=sizeof(cmd) || command(fd,cmd) ? -1 : 0;
}
static void observe_page_event(const char *message) {
    const char *method=top_level_field(message,"method");
    const char *params=top_level_field(message,"params");
    observe_network_event(method,params);
    if(json_string_is(method,"Page.frameNavigated") && params) {
        const char *frame=top_level_field(params,"frame");
        if(frame && !top_level_field(frame,"parentId")) {
            /* Retain only the current fixed-origin main-frame identity,
             * never emit it. Clear observations on a new main navigation. */
            page_evidence &= ~(DOC_COMMIT|DOC_DOM|DOC_LOAD|DOC_PAINT|DOC_CONTENTFUL_PAINT);
            root_frame_id[0]=0;
            if(json_string_is(top_level_field(frame,"url"),"http://10.0.2.100:8080/") ||
               json_string_is(top_level_field(frame,"url"),navigation_url)) {
                const char *id=top_level_field(frame,"id");
                if(id && *id=='"') {
                    size_t n=strcspn(id+1,"\"\\");
                    if(n>0 && n<sizeof(root_frame_id) && id[n+1]=='"') {
                        memcpy(root_frame_id,id+1,n);
                        root_frame_id[n]=0;
                    }
                }
                page_evidence|=DOC_COMMIT;
            }
        }
    }
    if(!(page_evidence&DOC_COMMIT)) return;
    if(json_string_is(method,"Page.domContentEventFired")) page_evidence|=DOC_DOM;
    else if(json_string_is(method,"Page.loadEventFired")) page_evidence|=DOC_LOAD;
    else if(json_string_is(method,"Page.lifecycleEvent") && params && root_frame_id[0] &&
            json_string_is(top_level_field(params,"frameId"),root_frame_id)) {
        const char *name=top_level_field(params,"name");
        if(json_string_is(name,"firstPaint")) page_evidence|=DOC_PAINT;
        else if(json_string_is(name,"firstContentfulPaint")) page_evidence|=DOC_CONTENTFUL_PAINT;
    }
}
static void observe_navigation_result(const char *message) {
    const char *result=top_level_field(message,"result");
    const char *error=result?top_level_field(result,"errorText"):NULL;
    const char *download=result?top_level_field(result,"isDownload"):NULL;
    if(!result || (error && !json_string_is(error,"")) ||
       (download && !strncmp(download,"true",4))) page_evidence|=DOC_NAV_ERROR;
    else page_evidence|=DOC_NAV_ACK;
}
static int fullpage_ready(void) {
    const unsigned int required=DOC_NAV_ACK|DOC_COMMIT|DOC_DOM|DOC_LOAD;
    return (page_evidence&required)==required && !(page_evidence&DOC_NAV_ERROR);
}
/* Contentful paint is an extra external-reference gate, not pixel fidelity proof. */
static int external_document_ready(void) {
    return fullpage_ready() && (page_evidence&DOC_CONTENTFUL_PAINT)!=0;
}
static void emit_page_evidence(void) {
    char marker[240];
    int n=snprintf(marker,sizeof(marker),
        "GUEST_PAGE_EVIDENCE nav_ack=%u nav_error=%u commit=%u dom=%u load=%u paint=%u contentful_paint=%u lifecycle_ack=%u\n",
        (unsigned int)!!(page_evidence&DOC_NAV_ACK),(unsigned int)!!(page_evidence&DOC_NAV_ERROR),
        (unsigned int)!!(page_evidence&DOC_COMMIT),(unsigned int)!!(page_evidence&DOC_DOM),
        (unsigned int)!!(page_evidence&DOC_LOAD),(unsigned int)!!(page_evidence&DOC_PAINT),
        (unsigned int)!!(page_evidence&DOC_CONTENTFUL_PAINT),(unsigned int)!!(page_evidence&DOC_LIFECYCLE_ACK));
    if(n>0 && (size_t)n<sizeof(marker)) capture_marker(marker);
}
#endif

/*
 * Wait for a precise matching top-level command id, discarding untrusted
 * notifications and unrelated replies. Neither event bodies nor page data
 * are ever written to the guest serial console.
 */
static int await_id(int fd, int expected, unsigned int seconds,
                    char **matched) {
    uint64_t deadline = monotonic_millis() + (uint64_t)seconds * 1000U;
    for (unsigned int frames = 0; frames < 4096U; ++frames) {
        uint64_t now = monotonic_millis();
        if (now >= deadline) {
            fprintf(stderr, "MCP_CDP_ERROR_ACK_TIMEOUT\n");
            return -1;
        }
        int remaining = (int)(deadline - now);
        if (remaining > 2500) remaining = 2500;
        struct pollfd pfd = { .fd = fd, .events = POLLIN, .revents = 0 };
        int ready = poll(&pfd, 1, remaining);
        if (ready == 0) continue;
        if (ready < 0 && errno == EINTR) continue;
        if (ready < 0 || !(pfd.revents & POLLIN)) {
            fprintf(stderr, "MCP_CDP_ERROR_PROTOCOL\n");
            return -1;
        }
        char *message = NULL;
        size_t size = 0;
        if (ws_next_message(fd, &message, &size)) {
            receive_failure();
            return -1;
        }
        (void)size;
#ifdef MCP_CAPTURE_SCREENCAST
        if(process_fetch_event(fd,message)) {
            free(message);
            fprintf(stderr,"MCP_CDP_ERROR_COMMAND\n");
            return -1;
        }
        observe_page_event(message);
#endif
        if (response_id(message, expected)) {
            if (top_level_field(message, "error")) {
                free(message);
                fprintf(stderr, "MCP_CDP_ERROR_COMMAND\n");
                return -1;
            }
            *matched = message;
            return 0;
        }
        free(message);
    }
    fprintf(stderr, "MCP_CDP_ERROR_FRAME_LIMIT\n");
    return -1;
}

static int command_ack(int fd, const char *json, int id,
                       unsigned int seconds, const char *stage) {
    if (command(fd, json)) return 91;
    char *result = NULL;
    if (await_id(fd, id, seconds, &result)) {
        fprintf(stderr, "MCP_CDP_STAGE_%s_FAILED\n", stage);
        return 92;
    }
#ifdef MCP_CAPTURE_SCREENCAST
    if(id==3) observe_navigation_result(result);
#endif
    free(result);
    fprintf(stderr, "MCP_CDP_STAGE_%s_OK\n", stage);
    return 0;
}

/* Drain lifecycle events while the page renders instead of sleeping while
 * Chrome backs up its WebSocket event producer on a busy real page. */
static int drain_for(int fd, unsigned int seconds) {
    uint64_t deadline = monotonic_millis() + (uint64_t)seconds * 1000U;
    for (unsigned int frames = 0; frames < 4096U; ++frames) {
        uint64_t now = monotonic_millis();
        if (now >= deadline) return 0;
        int remaining = (int)(deadline - now);
        if (remaining > 1000) remaining = 1000;
        struct pollfd pfd = { .fd = fd, .events = POLLIN, .revents = 0 };
        int ready = poll(&pfd, 1, remaining);
        if (ready == 0) continue;
        if (ready < 0 && errno == EINTR) continue;
        if (ready < 0 || !(pfd.revents & POLLIN)) {
            fprintf(stderr, "MCP_CDP_STAGE_DRAIN_FAILED\n");
            return 92;
        }
        char *message = NULL;
        size_t size = 0;
        if (ws_next_message(fd, &message, &size)) {
            receive_failure();
            fprintf(stderr, "MCP_CDP_STAGE_DRAIN_FAILED\n");
            return 92;
        }
        (void)size;
#ifdef MCP_CAPTURE_SCREENCAST
        if(process_fetch_event(fd,message)) {
            free(message);
            fprintf(stderr,"MCP_CDP_ERROR_COMMAND\n");
            return -1;
        }
        observe_page_event(message);
#endif
        free(message);
    }
    fprintf(stderr, "MCP_CDP_STAGE_DRAIN_FAILED\n");
    return 92;
}

#ifdef MCP_CAPTURE_SCREENCAST
/* Read only the fixed allowlisted guest kernel token generated by host PHP. */
static const char *selected_path(int fullpage) {
    char line[4096];
    FILE *f=fopen("/proc/cmdline","r");
    if (!f) return NULL;
    int ok=fgets(line,sizeof(line),f)!=NULL && strchr(line,'\n')!=NULL;
    fclose(f);
    if (!ok) return NULL;
    const char *mode=fullpage?"surface":"screencast";
    int seen=0;
    for (char *p=strtok(line," \r\n\t");p;p=strtok(NULL," \r\n\t")) {
        if (strncmp(p,"mcp_capture_path=",17)) continue;
        if (seen++) return NULL;
        const char *v=p+17;
        if (!strcmp(v,"surface")) mode="surface";
        else if (!strcmp(v,"view")) mode="view";
        else if (!strcmp(v,"screencast")) mode="screencast";
        else if (!strcmp(v,"beginframe")) mode="beginframe";
        else return NULL;
    }
    return fullpage && strcmp(mode,"surface") ? NULL : mode;
}
static int requested_external_capture(void) {
    char line[4096];
    FILE *f=fopen("/proc/cmdline","r");
    if (!f) return -1;
    int ok=fgets(line,sizeof(line),f)!=NULL && strchr(line,'\n')!=NULL;
    fclose(f);
    if (!ok) return -1;
    int selected=0,seen=0;
    for (char *p=strtok(line," \r\n\t");p;p=strtok(NULL," \r\n\t")) {
        if (strncmp(p,"mcp_external_capture=",21)) continue;
        if (seen++ || (strcmp(p,"mcp_external_capture=0") && strcmp(p,"mcp_external_capture=1"))) return -1;
        selected=!strcmp(p,"mcp_external_capture=1");
    }
    return selected;
}
static void capture_marker(const char *marker) {
    int console=open("/dev/console",O_WRONLY|O_NONBLOCK|O_CLOEXEC);
    if (console>=0) {
        ssize_t written=write(console,marker,strlen(marker));
        if (written<0 || (size_t)written!=strlen(marker))
            fputs("MCP_CDP_PATH_MARKER_WRITE_FAILED\n",stderr);
        close(console);
    }
}
/* Fixed, content-free resource evidence. Browser log matching is a hint,
 * never a raw log, page string, URL, process list or claim of causality. */
static const char *browser_log_class(const char *log) {
    if (strstr(log,"Out of memory") || strstr(log,"out of memory") ||
        strstr(log,"Failed to allocate") || strstr(log,"Cannot allocate memory"))
        return "memory";
    if (strstr(log,"GPU process exited unexpectedly") ||
        strstr(log,"GPU process isn't usable") || strstr(log,"ContextResult::kFatalFailure"))
        return "gpu";
    if (strstr(log,"Render process gone") || strstr(log,"Renderer process crashed"))
        return "renderer";
    if (strstr(log,"No space left on device")) return "storage";
    return "none";
}
static const char *resource_bucket(uint64_t kib,int known) {
    if (!known) return "unknown";
    if (kib<16384U) return "lt16m";
    if (kib<65536U) return "16to64m";
    if (kib<262144U) return "64to256m";
    return "ge256m";
}
static void guest_health(int after) {
    unsigned long long avail=0;
    int known=0;
    FILE *f=fopen("/proc/meminfo","r");
    if (f) {
        char line[256];
        for (int i=0;i<64 && fgets(line,sizeof(line),f);++i) {
            if (sscanf(line,"MemAvailable: %llu kB",&avail)==1) { known=1; break; }
        }
        fclose(f);
    }
    struct statfs shm;
    int mounted=statfs("/dev/shm",&shm)==0 && (unsigned long)shm.f_type==0x01021994UL;
    uint64_t free_kib=mounted ? ((uint64_t)shm.f_bavail*(uint64_t)shm.f_bsize)/1024U : 0;
    char log[16385]={0};
    int fd=open("/tmp/mcp-cdp-browser-log",O_RDONLY|O_NOFOLLOW|O_NONBLOCK|O_CLOEXEC);
    const char *cls="unknown";
    if (fd>=0) {
        struct stat st;
        if (!fstat(fd,&st) && S_ISREG(st.st_mode) && st.st_size>=0) {
            off_t offset=st.st_size>(off_t)(sizeof(log)-1)?st.st_size-(off_t)(sizeof(log)-1):0;
            if (lseek(fd,offset,SEEK_SET)>=0) {
                ssize_t n=read(fd,log,sizeof(log)-1);
                if (n>=0) { log[n]='\0'; cls=browser_log_class(log); }
            }
        }
        close(fd);
    }
    char marker[180];
    int n=snprintf(marker,sizeof(marker),"GUEST_HEALTH_%s mem=%s shm=%s browser=%s\n",
        after?"POST":"PRE",resource_bucket((uint64_t)avail,known),resource_bucket(free_kib,mounted),cls);
    if (n>0 && (size_t)n<sizeof(marker)) capture_marker(marker);
}

/* Request readback on the first frame after navigation/layout, not only
 * after two unsampled frames that may consume the compositor damage.
 * Retain two acknowledged frames and the real PNG dimension gate.
 * Never synthesize or modify page pixels. */
static int capture_beginframe(int fd,unsigned int width,unsigned int height) {
    int saved=0;
    for (int attempt=0;attempt<6;++attempt) {
        char cmd[256];
        int id=31+attempt;
        int n=snprintf(cmd,sizeof(cmd),
            "{\"id\":%d,\"method\":\"HeadlessExperimental.beginFrame\",\"params\":{\"screenshot\":{\"format\":\"png\"}}}",id);
        if(n<=0||(size_t)n>=sizeof(cmd)||command(fd,cmd)) { if(saved) unlink(SCREENSHOT); return 91; }
        char *message=NULL;
        if(await_id(fd,id,attempt<2?12:8,&message)) {
            if(saved) unlink(SCREENSHOT);
            fprintf(stderr,"MCP_CDP_STAGE_CAPTURE_FAILED\n"); return 92;
        }
        if(attempt==0) capture_marker("GUEST_BEGINFRAME_FIRST_ACK\n");
        if(attempt==1) capture_marker("GUEST_BEGINFRAME_SECOND_ACK\n");
        const char *result=top_level_field(message,"result");
        const char *damage=result?top_level_field(result,"hasDamage"):NULL;
        if(damage && !strncmp(damage,"true",4)) capture_marker("GUEST_BEGINFRAME_DAMAGE_YES\n");
        else if(damage && !strncmp(damage,"false",5)) capture_marker("GUEST_BEGINFRAME_DAMAGE_NO\n");
        const char *data=result?top_level_field(result,"screenshotData"):NULL;
        const char *end=data&&*data=='"'?strchr(data+1,'"'):NULL;
        if(!data || (end && end==data+1)) {
            capture_marker("GUEST_BEGINFRAME_DATA_ABSENT\n");
            // Never reuse an earlier image if a later frame reports new damage.
            if(saved && (!damage || strncmp(damage,"false",5))) { unlink(SCREENSHOT); saved=0; }
        } else {
            capture_marker("GUEST_BEGINFRAME_DATA_PRESENT\n");
            if(saved) { unlink(SCREENSHOT); saved=0; }
            int ok=end&&(size_t)(end-data-1)<=MAX_CDP &&
                decode_png(data+1,(size_t)(end-data-1),width,height)==0;
            if(!ok) {
                free(message);
                capture_marker("GUEST_BEGINFRAME_DATA_INVALID\n");
                fprintf(stderr,"MCP_CDP_STAGE_CAPTURE_FAILED\n"); return 95;
            }
            saved=1;
        }
        free(message);
        if(attempt>=1 && saved) {
            /* Explicit frames can trigger firstContentfulPaint themselves.
             * Drain that event before accepting an external reference. */
            if(external_capture && drain_for(fd,1)) { unlink(SCREENSHOT); return 92; }
            if(!external_capture || external_document_ready()) {
                capture_marker("GUEST_BEGINFRAME_PNG_OK\n");
                return 0;
            }
        }
        if(attempt<5 && drain_for(fd,attempt==0?1:2)) { if(saved) unlink(SCREENSHOT); return 92; }
    }
    if(external_capture && !external_document_ready()) {
        if(saved) unlink(SCREENSHOT);
        capture_marker("GUEST_EXTERNAL_NOT_READY\n");
        return 98;
    }
    fprintf(stderr,"MCP_CDP_STAGE_CAPTURE_FAILED\n"); return 95;
}
/* Alternate real-pixel compositor path. Only an owned, already navigated
 * viewport; no scrolling, resize, remote service, or synthetic bitmap.
 * All frames remain private, and dimension validation is unchanged. */
static int capture_screencast(int fd, unsigned int width, unsigned int height) {
    char cmd[320];
    int n = snprintf(cmd, sizeof(cmd),
        "{\"id\":21,\"method\":\"Page.startScreencast\","
        "\"params\":{\"format\":\"png\",\"maxWidth\":%u,\"maxHeight\":%u,\"everyNthFrame\":1}}",
        width, height);
    if (n <= 0 || (size_t)n >= sizeof(cmd) || command(fd, cmd)) return 91;
    uint64_t deadline = monotonic_millis() + (uint64_t)MCP_CAPTURE_ACK_SECONDS * 1000U;
    int accepted = 0, saved = 0, frame_seen = 0;
    for (unsigned int frames=0; frames<4096U; ++frames) {
        uint64_t now = monotonic_millis();
        if (now >= deadline) break;
        int remaining = (int)(deadline-now);
        if (remaining > 2500) remaining=2500;
        struct pollfd pfd={.fd=fd,.events=POLLIN,.revents=0};
        int ready=poll(&pfd,1,remaining);
        if (ready==0 || (ready<0 && errno==EINTR)) continue;
        if (ready<0 || !(pfd.revents & POLLIN)) break;
        char *message=NULL;
        size_t size=0;
        if (ws_next_message(fd,&message,&size)) {
            receive_failure();
            break;
        }
        (void)size;
        if(process_fetch_event(fd,message)) {
            free(message);
            fprintf(stderr,"MCP_CDP_ERROR_COMMAND\n");
            return -1;
        }
        observe_page_event(message);
        if (response_id(message,21)) {
            if (top_level_field(message,"error")) {
                free(message);
                fprintf(stderr,"MCP_CDP_ERROR_COMMAND\n");
                break;
            }
            accepted=1;
            capture_marker("GUEST_SCREENCAST_ACK\n");
        } else {
            const char *method=top_level_field(message,"method");
            static const char name[]="\"Page.screencastFrame\"";
            if (method && !strncmp(method,name,sizeof(name)-1)) {
                if (!frame_seen) { capture_marker("GUEST_SCREENCAST_FRAME\n"); frame_seen=1; }
                const char *params=top_level_field(message,"params");
                const char *sid=params ? top_level_field(params,"sessionId") : NULL;
                const char *data=params ? top_level_field(params,"data") : NULL;
                char *tail=NULL;
                errno=0;
                long session=sid && *sid>='0' && *sid<='9' ? strtol(sid,&tail,10) : -1;
                if (errno || !tail || session<0 || session>2147483647L ||
                    (*skip_space(tail)!=',' && *skip_space(tail)!='}')) {
                    free(message);
                    break;
                }
                n=snprintf(cmd,sizeof(cmd),
                    "{\"id\":22,\"method\":\"Page.screencastFrameAck\",\"params\":{\"sessionId\":%ld}}",session);
                if (n<=0 || (size_t)n>=sizeof(cmd) || command(fd,cmd)) {
                    free(message);
                    break;
                }
                if (!saved && data && *data=='"') {
                    const char *end=strchr(data+1,'"');
                    if (end && (size_t)(end-data-1)<=MAX_CDP &&
                        decode_png(data+1,(size_t)(end-data-1),width,height)==0) {
                        saved=1;
                        capture_marker("GUEST_SCREENCAST_VALID_PNG\n");
                    }
                }
            }
        }
        free(message);
        if (accepted && saved) {
            /* Stop the cast; socket closure also destroys the owned session. */
            if (command_ack(fd,"{\"id\":23,\"method\":\"Page.stopScreencast\"}",23,5,"CAPTURE")) {
                unlink(SCREENSHOT);
                return 92;
            }
            fprintf(stderr,"MCP_CDP_SCREENCAST_PNG_OK\n");
            return 0;
        }
    }
    if (saved) unlink(SCREENSHOT);
    fprintf(stderr,"MCP_CDP_ERROR_ACK_TIMEOUT\nMCP_CDP_STAGE_CAPTURE_FAILED\n");
    return 92;
}
#endif


#ifdef MCP_CAPTURE_SCREENCAST
/* Read a single bounded ASCII HTML id. Never accept arbitrary URLs, JS or selectors. */
static int requested_anchor(char out[129]) {
    char line[4096];
    FILE *f=fopen("/proc/cmdline","r");
    if (!f) return -1;
    int ok=fgets(line,sizeof(line),f)!=NULL && strchr(line,'\n')!=NULL;
    fclose(f);
    if (!ok) return -1;
    out[0]=0;
    for(char *p=strtok(line," \r\n\t");p;p=strtok(NULL," \r\n\t")) {
        if(strncmp(p,"mcp_anchor_hex=",15)) continue;
        const char *v=p+15;
        size_t n=strlen(v);
        if(out[0] || !n || n>256 || n%2) return -1;
        const char *hex="0123456789abcdef";
        for(size_t i=0;i<n;i+=2) {
            const char *a=strchr(hex,v[i]), *b=strchr(hex,v[i+1]);
            if(!a || !b) return -1;
            unsigned char c=(unsigned char)((a-hex)*16+(b-hex));
            if(!((c>='A'&&c<='Z')||(c>='a'&&c<='z')||(c>='0'&&c<='9')||
                 c=='_'||c=='-'||c=='.'||c==':')) return -1;
            out[i/2]=(char)c;
        }
        out[n/2]=0;
    }
    return 0;
}
static int node_number(const char *obj) {
    if(!obj) return -1;
    const char *v=top_level_field(obj,"nodeId");
    if(!v || *v<'0' || *v>'9') return -1;
    char *end=NULL;
    errno=0;
    long id=strtol(v,&end,10);
    if(errno || end==v || id<0 || id>2147483647L) return -1;
    end=(char *)skip_space(end);
    if(*end!=',' && *end!='}') return -1;
    return (int)id;
}
static int position_anchor(int fd,const char *anchor) {
    char *reply=NULL, cmd[384];
    if(command(fd,"{\"id\":41,\"method\":\"DOM.getDocument\",\"params\":{\"depth\":0}}") ||
       await_id(fd,41,8,&reply)) goto fail;
    const char *r=top_level_field(reply,"result");
    int root=node_number(r?top_level_field(r,"root"):NULL);
    free(reply); reply=NULL;
    if(root<=0) goto fail;
    int n=snprintf(cmd,sizeof(cmd),
        "{\"id\":42,\"method\":\"DOM.querySelector\",\"params\":{\"nodeId\":%d,\"selector\":\"[id=\\\"%s\\\"]\"}}",
        root,anchor);
    if(n<=0 || (size_t)n>=sizeof(cmd) || command(fd,cmd) || await_id(fd,42,8,&reply)) goto fail;
    int target=node_number(top_level_field(reply,"result"));
    free(reply); reply=NULL;
    if(target==0) {
        capture_marker("GUEST_ANCHOR_NOT_FOUND\n");
        return 97;
    }
    if(target<0) goto fail;
    n=snprintf(cmd,sizeof(cmd),
        "{\"id\":43,\"method\":\"DOM.scrollIntoViewIfNeeded\",\"params\":{\"nodeId\":%d}}",target);
    if(n<=0 || (size_t)n>=sizeof(cmd) || command_ack(fd,cmd,43,8,"ANCHOR") || drain_for(fd,1)) goto fail;
    return 0;
fail:
    free(reply);
    capture_marker("GUEST_ANCHOR_FAILED\n");
    return 97;
}
static int anchor_page_offset(const char *metrics,unsigned int *out) {
    const char *r=top_level_field(metrics,"result");
    const char *v=r?top_level_field(r,"cssVisualViewport"):NULL;
    const char *y=v?top_level_field(v,"pageY"):NULL;
    if(!y) return -1;
    char *end=NULL;
    errno=0;
    double raw=strtod(y,&end);
    if(errno || end==y || !(raw>=0.0) || raw>100000000.0) return -1;
    end=(char *)skip_space(end);
    if(*end!=',' && *end!='}') return -1;
    *out=(unsigned int)raw;
    return 0;
}
#endif

static int screenshot(int fd, unsigned int width, unsigned int height, int nojs, int fullpage) {
    int result = command_ack(fd, "{\"id\":1,\"method\":\"Page.enable\"}",
                             1, 12, "PAGE");
    if (result) return result;
    char cmd[256];
    int n = snprintf(cmd, sizeof(cmd),
        "{\"id\":2,\"method\":\"Emulation.setDeviceMetricsOverride\","
        "\"params\":{\"width\":%u,\"height\":%u,"
        "\"deviceScaleFactor\":1,\"mobile\":false}}", width, height);
    if (n <= 0 || (size_t)n >= sizeof(cmd)) return 91;
    result = command_ack(fd, cmd, 2, 12, "VIEWPORT");
    if (result) return result;
    if (nojs) {
        result = command_ack(fd,
            "{\"id\":10,\"method\":\"Emulation.setScriptExecutionDisabled\","
            "\"params\":{\"value\":true}}", 10, 12, "SCRIPT");
        if (result) return result;
    }
#ifdef MCP_CAPTURE_SCREENCAST
    /* Enable fixed lifecycle observation; failure is diagnostic, not a new gate. */
    if (!command_ack(fd, "{\"id\":11,\"method\":\"Page.setLifecycleEventsEnabled\",\"params\":{\"enabled\":true}}",11,5,"LIFECYCLE")) page_evidence|=DOC_LIFECYCLE_ACK;
#endif
    /* Ensure the real HTML document has committed before starting the
     * rendering interval. Fixed endpoint; no arbitrary URL or token input. */
#ifdef MCP_CAPTURE_SCREENCAST
    external_capture=requested_external_capture();
    if(external_capture<0) return 80;
    if(external_capture && !command_ack(fd,"{\"id\":12,\"method\":\"Network.enable\"}",12,5,"NETWORK")) net_ack=1;
    if(external_capture) {
        result=command_ack(fd,"{\"id\":13,\"method\":\"Fetch.enable\",\"params\":{\"patterns\":[{\"urlPattern\":\"https://*\",\"requestStage\":\"Request\"},{\"urlPattern\":\"http://*\",\"requestStage\":\"Request\"}]}}",13,5,"FETCH");
        if(result) return result;
    }
    char anchor[129];
    if(requested_anchor(anchor)) return 97;
    if(anchor[0]) {
        n=snprintf(navigation_url,sizeof(navigation_url),"http://10.0.2.100:8080/#%s",anchor);
        if(n<=0 || (size_t)n>=sizeof(navigation_url)) return 97;
    }
    n=snprintf(cmd,sizeof(cmd),"{\"id\":3,\"method\":\"Page.navigate\",\"params\":{\"url\":\"%s\"}}",navigation_url);
    if(n<=0 || (size_t)n>=sizeof(cmd)) return 97;
    result=command_ack(fd,cmd,3,35,"NAVIGATE");
#else
    result = command_ack(fd, "{\"id\":3,\"method\":\"Page.navigate\","
        "\"params\":{\"url\":\"http://10.0.2.100:8080/\"}}",
        3, 35, "NAVIGATE");
#endif
    if (result) return result;
    result = drain_for(fd, 14);
    if (result) return result;
    /* Research: isolate stopLoading from explicit-frame capture. Keep the
     * existing bounded drain, deadline, geometry and real PNG validation.
     * Other capture paths retain their original navigation behavior. */
#ifdef MCP_CAPTURE_SCREENCAST
    const char *research_path=selected_path(fullpage);
    if (!research_path) return 80;
    if (fullpage || external_capture) {
        /* Same bounded host/guest watchdogs. Give external resources more
         * time before measuring or accepting a viewport. */
        uint64_t ready_deadline=monotonic_millis()+(external_capture?48000U:24000U);
        while (!fullpage_ready() && monotonic_millis()<ready_deadline &&
               !(page_evidence&DOC_NAV_ERROR)) {
            if(drain_for(fd,1)) return 92;
        }
        if(!fullpage_ready()) {
            capture_marker(fullpage?"GUEST_FULLPAGE_NOT_READY\n":"GUEST_EXTERNAL_NOT_READY\n");
            return 98;
        }
        if(fullpage) capture_marker("GUEST_FULLPAGE_READY\n");
    } else if (strcmp(research_path,"beginframe")) {
#endif
        result = command_ack(fd, "{\"id\":4,\"method\":\"Page.stopLoading\"}",
                             4, 12, "STOP");
        if (result) return result;
#ifdef MCP_CAPTURE_SCREENCAST
    }
#endif
    result = drain_for(fd, 2);
    if (result) return result;
    /* Page.getLayoutMetrics distinguishes a responsive renderer/layout
     * from an unresponsive compositor without exposing geometry or content. */
    unsigned int image_height = height, start_y = 0;
#ifdef MCP_CAPTURE_SCREENCAST
    if(anchor[0] && (result=position_anchor(fd,anchor))) return result;
#endif
    if (command(fd, "{\"id\":6,\"method\":\"Page.getLayoutMetrics\"}"))
        return 91;
    char *metrics = NULL;
    if (await_id(fd, 6, 12, &metrics)) {
        fprintf(stderr, "MCP_CDP_STAGE_LAYOUT_FAILED\n");
        return 92;
    }
    unsigned int cap = 0;
    int truncated = 0;
#ifdef MCP_CAPTURE_SCREENCAST
    if (fullpage) {
        char cmdline[4096];
        FILE *cmdfile = fopen("/proc/cmdline", "r");
        if (!cmdfile) { free(metrics); return 96; }
        int ok = fgets(cmdline, sizeof(cmdline), cmdfile) != NULL && strchr(cmdline, '\n') != NULL;
        fclose(cmdfile);
        if (!ok) { free(metrics); return 96; }
        for (char *p = strtok(cmdline, " \r\n\t"); p; p = strtok(NULL, " \r\n\t")) {
            if (strncmp(p, "mcp_fullpage_cap=", 17)) continue;
            if (cap || strcmp(p + 17, "6000")) { free(metrics); return 96; }
            cap = 6000U;
        }
    }
#endif
#ifdef MCP_CAPTURE_SCREENCAST
    if(fullpage && anchor[0] && anchor_page_offset(metrics,&start_y)) {
        free(metrics);
        capture_marker("GUEST_ANCHOR_FAILED\n");
        return 97;
    }
#endif
    if (fullpage && measured_page_height(metrics, width, height, cap, start_y, &image_height, &truncated)) {
        free(metrics);
        fprintf(stderr, "MCP_CDP_ERROR_DIMENSIONS\n");
        fprintf(stderr, "MCP_CDP_STAGE_LAYOUT_FAILED\n");
        return 96;
    }
    free(metrics);
#ifdef MCP_CAPTURE_SCREENCAST
    if (cap) capture_marker("GUEST_FULLPAGE_CAP_APPLIED\n");
    if (truncated) capture_marker("GUEST_FULLPAGE_TRUNCATED\n");
#endif
    fprintf(stderr, "MCP_CDP_STAGE_LAYOUT_OK\n");
    /*
     * Live WordPress layout commands ACK but compositor capture can stall
     * on an idle/background target. Activate ONLY this owned guest tab and
     * allow one bounded second for a new frame before real surface capture.
     * CDP stays guest-only: no new target, URL or external listener.
     */
#ifdef MCP_CAPTURE_SCREENCAST
    const char *mode=selected_path(fullpage);
    if (!mode) return 80;
    /* Reproduce the historical view path without explicit activation. */
    if (strcmp(mode,"view")) {
#endif
    result = command_ack(fd, "{\"id\":7,\"method\":\"Page.bringToFront\"}",
                         7, 12, "ACTIVATE");
    if (result) return result;
    result = drain_for(fd, 1);
    if (result) return result;
#ifdef MCP_CAPTURE_SCREENCAST
    }
    capture_marker(!strcmp(mode,"beginframe") ? "GUEST_CAPTURE_PATH_BEGINFRAME\n" :
        (!strcmp(mode,"view") ? "GUEST_CAPTURE_PATH_VIEW\n" :
        (!strcmp(mode,"screencast") ? "GUEST_CAPTURE_PATH_SCREENCAST\n" :
        "GUEST_CAPTURE_PATH_SURFACE\n")));
    guest_health(0);
    if (!strcmp(mode,"beginframe")) {
        /* Explicit viewport-only experiment: provoke surface invalidation,
         * then restore the exact requested geometry before PNG readback.
         * May dispatch resize events; never apply to full-page or auto. */
        char viewport_cmd[320];
        unsigned int changed_height=height==8192U?height-1U:height+1U;
        for(int pass=0;pass<2;++pass) {
            unsigned int h=pass==0?changed_height:height;
            int id=27+pass;
            int length=snprintf(viewport_cmd,sizeof(viewport_cmd),
                "{\"id\":%d,\"method\":\"Emulation.setDeviceMetricsOverride\","
                "\"params\":{\"width\":%u,\"height\":%u,\"deviceScaleFactor\":1,\"mobile\":false}}",
                id,width,h);
            if(length<=0||(size_t)length>=sizeof(viewport_cmd)||command_ack(fd,viewport_cmd,id,12,"VIEWPORT")) return 92;
            if(drain_for(fd,1)) return 92;
        }
        if(command_ack(fd,"{\"id\":29,\"method\":\"Page.getLayoutMetrics\"}",29,12,"LAYOUT")) return 92;
        if(anchor[0]) {
            if((result=position_anchor(fd,anchor))) return result;
            capture_marker("GUEST_ANCHOR_APPLIED\n");
        }
        return capture_beginframe(fd,width,height);
    }
    if(anchor[0]) capture_marker("GUEST_ANCHOR_APPLIED\n");
    if (!strcmp(mode,"screencast")) return capture_screencast(fd,width,height);
#endif
    char capture_command[320];
    if (fullpage) {
#ifdef MCP_CAPTURE_SCREENCAST
        if(!fullpage_ready()) {
            capture_marker("GUEST_FULLPAGE_NOT_READY\n");
            return 98;
        }
#endif
        /* CDP captures the actual CSS document, without resizing the viewport
         * and changing responsive/sticky layout rules. The explicit clip
         * keeps PNG dimensions aligned with the bounded page geometry. */
        n = snprintf(capture_command, sizeof(capture_command),
            "{\"id\":5,\"method\":\"Page.captureScreenshot\","
            "\"params\":{\"format\":\"png\",\"optimizeForSpeed\":" MCP_CAPTURE_OPTIMIZE_FOR_SPEED ",\"fromSurface\":true,"
            "\"captureBeyondViewport\":true,\"clip\":"
            "{\"x\":0,\"y\":%u,\"width\":%u,\"height\":%u,\"scale\":1}}}",
            start_y, width, image_height);
    }
#ifdef MCP_CAPTURE_SCREENCAST
    else if (!strcmp(mode,"view")) {
        /* Reproduce the actual beta.140 viewport CDP request. The
         * optimizeForSpeed field was absent in the two historical live
         * successful captures. Keep current deadlines and PNG checks. */
        n = snprintf(capture_command,sizeof(capture_command),
            "{\"id\":5,\"method\":\"Page.captureScreenshot\","
            "\"params\":{\"format\":\"png\",\"fromSurface\":false,\"captureBeyondViewport\":false}}");
    }
#endif
    else {
        n = snprintf(capture_command, sizeof(capture_command),
            "{\"id\":5,\"method\":\"Page.captureScreenshot\","
            "\"params\":{\"format\":\"png\",\"optimizeForSpeed\":" MCP_CAPTURE_OPTIMIZE_FOR_SPEED ",\"fromSurface\":%s,"
            "\"captureBeyondViewport\":false}}",
#ifdef MCP_CAPTURE_SCREENCAST
            !strcmp(mode,"view")?"false":"true");
#else
            "true");
#endif
    }
    if (n <= 0 || (size_t)n >= sizeof(capture_command) ||
        command(fd, capture_command)) return 91;
    char *message = NULL;
    if (await_id(fd, 5, MCP_CAPTURE_ACK_SECONDS, &message)) {
        fprintf(stderr, "MCP_CDP_STAGE_CAPTURE_FAILED\n");
        return 92;
    }
    const char *tag = strstr(message, "\"data\":\"");
    if (!tag) {
        free(message);
        fprintf(stderr, "MCP_CDP_STAGE_CAPTURE_FAILED\n");
        return 93;
    }
    const char *begin = tag + 8;
    const char *end = strchr(begin, '"');
    if (!end || (size_t)(end - begin) > MAX_CDP) {
        free(message);
        return 94;
    }
    result = decode_png(begin, (size_t)(end - begin), width, image_height);
    free(message);
    return result == 0 ? 0 : 95;
}

/* Research-only opt-in: private guest artifact, never stdout or telemetry.
 * Host extraction and sanitization are deliberately not enabled yet. */
#ifdef MCP_CAPTURE_DOM_EXPERIMENT
static void capture_dom_snapshot(int fd) {
    char *reply = NULL;
    const char *request = "{\"id\":901,\"method\":\"DOMSnapshot.captureSnapshot\","
        "\"params\":{\"computedStyles\":[\"display\",\"position\",\"color\","
        "\"background-color\",\"font-family\",\"font-size\",\"font-weight\","
        "\"line-height\",\"padding\",\"margin\",\"gap\",\"grid-template-columns\"],"
        "\"includeDOMRects\":true,\"includePaintOrder\":true}}";
    if (command(fd, request) || await_id(fd, 901, 8, &reply)) {
        free(reply);
        return;
    }
    size_t size = strlen(reply);
    if (!size || size > 2097152U || !top_level_field(reply, "result")) {
        free(reply);
        return;
    }
    const char *path = "/tmp/mcp-dom-experiment.json";
    int out = open(path, O_WRONLY | O_CREAT | O_EXCL | O_NOFOLLOW | O_CLOEXEC, 0600);
    if (out >= 0) {
        size_t offset = 0;
        while (offset < size) {
            ssize_t n = write(out, reply + offset, size - offset);
            if (n < 0 && errno == EINTR) continue;
            if (n <= 0) break;
            offset += (size_t)n;
        }
        int closed = close(out);
        if (offset != size || closed) unlink(path);
    }
    free(reply);
}
#endif

int main(int argc, char **argv) {
    if (argc < 3 || argc > 5) return 80;
    int nojs = 0, fullpage = 0;
    for (int i = 3; i < argc; ++i) {
        if (!strcmp(argv[i], "--nojs") && !nojs) nojs = 1;
        else if (!strcmp(argv[i], "--fullpage") && !fullpage) fullpage = 1;
        else return 80;
    }
    char *end = NULL;
    long width = strtol(argv[1], &end, 10);
    if (!end || *end || width < 240 || width > 4096) return 80;
    long height = strtol(argv[2], &end, 10);
    if (!end || *end || height < 100 || height > 8192) return 80;
#ifdef MCP_CAPTURE_SHM_PROBE
    /* Verify the actual mounted filesystem in the release helper. */
    struct statfs shm;
    const char *marker = "GUEST_CAPTURE_SHM_OTHER\n";
    if (statfs("/dev/shm", &shm) == 0 && (unsigned long)shm.f_type == 0x01021994UL) {
        uint64_t bytes = (uint64_t)shm.f_blocks * (uint64_t)shm.f_bsize;
        if (bytes == 64ULL * 1024 * 1024) marker = "GUEST_CAPTURE_SHM_64M\n";
        else if (bytes == 256ULL * 1024 * 1024) marker = "GUEST_CAPTURE_SHM_256M\n";
    }
    fputs(marker, stderr);
    int console = open("/dev/console", O_WRONLY | O_NONBLOCK | O_CLOEXEC);
    if (console >= 0) {
        ssize_t written = write(console, marker, strlen(marker));
        if (written < 0 || (size_t)written != strlen(marker)) {
            fputs("GUEST_CAPTURE_SHM_CONSOLE_WRITE_FAILED\n", stderr);
        }
        close(console);
    }
#endif
    char path[300] = {0};
    if (http_browser_page_path(path, sizeof(path))) return 81;
    int fd = websocket_connect(path);
    if (fd < 0) return 82;
    int result = screenshot(fd, (unsigned int)width, (unsigned int)height,
                            nojs, fullpage);
#ifdef MCP_CAPTURE_SCREENCAST
    if(result==0 && external_capture) {
        if(drain_for(fd,1)) { unlink(SCREENSHOT); result=92; }
        else if(!external_document_ready()) {
            unlink(SCREENSHOT);
            capture_marker("GUEST_EXTERNAL_NOT_READY\n");
            result=98;
        }
    }
#endif
#ifdef MCP_CAPTURE_DOM_EXPERIMENT
    if (result == 0) capture_dom_snapshot(fd);
#endif
    close(fd);
#ifdef MCP_CAPTURE_SCREENCAST
    guest_health(1);
    emit_page_evidence();
    emit_network_evidence();
#endif
    return result;
}
