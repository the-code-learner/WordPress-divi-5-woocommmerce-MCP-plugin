/*
 * Diagnostic-only chronological GNU ld.so audit milestones and Linux maps
 * lookup. No heap, trace-to-disk, external PID, process attachment or network.
 * Events are retained only in a fixed ring until a SIGTRAP occurs. A handler
 * may use only async-signal-safe open/read/close/write and plain arithmetic.
 */
#ifndef MCP_CHROMIUM_AUDIT_MILESTONES_H
#define MCP_CHROMIUM_AUDIT_MILESTONES_H

#include <fcntl.h>
#include <stddef.h>
#include <stdint.h>
#include <unistd.h>

#define MCP_AUDIT_EVENT_LIMIT 24

struct mcp_audit_event {
    char phase[20];
    char image[96];
};

static struct mcp_audit_event mcp_audit_events[MCP_AUDIT_EVENT_LIMIT];
static volatile sig_atomic_t mcp_audit_event_count;
static volatile sig_atomic_t mcp_audit_preinit_seen;

static void mcp_audit_remember(const char *phase, const char *image) {
    unsigned i = (unsigned)mcp_audit_event_count % MCP_AUDIT_EVENT_LIMIT;
    size_t n;
    for (n = 0; phase[n] && n < sizeof(mcp_audit_events[i].phase) - 1; ++n) {
        mcp_audit_events[i].phase[n] = phase[n];
    }
    mcp_audit_events[i].phase[n] = '\0';
    for (n = 0; image[n] && n < sizeof(mcp_audit_events[i].image) - 1; ++n) {
        mcp_audit_events[i].image[n] = image[n];
    }
    mcp_audit_events[i].image[n] = '\0';
    ++mcp_audit_event_count;
}

static int mcp_hex_digit(char c) {
    if (c >= '0' && c <= '9') { return c - '0'; }
    if (c >= 'a' && c <= 'f') { return c - 'a' + 10; }
    if (c >= 'A' && c <= 'F') { return c - 'A' + 10; }
    return -1;
}

static int mcp_parse_hex(const char **cursor, uintptr_t *number) {
    int digit, count = 0;
    uintptr_t value = 0;
    while ((digit = mcp_hex_digit(**cursor)) >= 0 && count < 16) {
        value = (value << 4) | (uintptr_t)digit;
        ++*cursor;
        ++count;
    }
    *number = value;
    return count > 0;
}

static int mcp_matches(const char *left, const char *right) {
    while (*left && *right && *left == *right) {
        ++left;
        ++right;
    }
    return !*left && !*right;
}

/* Parses one kernel-generated /proc/self/maps line with bounded field input.
 * The caller zeroes 'name', and no path or raw absolute address is emitted. */
static void mcp_match_map_line(const char *line, uintptr_t ip, const char **kind,
                               char name[96], unsigned long *offset, int *matched) {
    const char *p = line, *base;
    uintptr_t begin, end, fileoff = 0;
    unsigned field;
    if (!mcp_parse_hex(&p, &begin) || *p != '-') { return; }
    ++p;
    if (!mcp_parse_hex(&p, &end) || !(ip >= begin && ip < end)) { return; }
    for (field = 0; field < 4; ++field) {
        while (*p == ' ') { ++p; }
        if (!*p) { return; }
        if (field == 1 && !mcp_parse_hex(&p, &fileoff)) { return; }
        while (*p && *p != ' ') { ++p; }
    }
    while (*p == ' ') { ++p; }
    *matched = 1;
    if (!*p) {
        *kind = "anonymous";
        return;
    }
    if (*p == '[') {
        if (mcp_matches(p, "[vdso]")) { *kind = "vdso"; }
        else if (mcp_matches(p, "[stack]")) { *kind = "stack"; }
        else { *kind = "pseudo"; }
        return;
    }
    if (*p != '/') {
        *kind = "other";
        return;
    }
    base = p;
    for (; *p && *p != ' ' && *p != '\n'; ++p) {
        if (*p == '/') { base = p + 1; }
    }
    size_t i = 0;
    for (; base[i] && base[i] != ' ' && base[i] != '\n' && i < 95; ++i) {
        char c = base[i];
        if (!((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') ||
              (c >= '0' && c <= '9') || c == '.' || c == '_' ||
              c == '-' || c == '+' || c == '~')) {
            *kind = "other";
            return;
        }
        name[i] = c;
    }
    if (!i || (base[i] && base[i] != ' ' && base[i] != '\n')) {
        name[0] = '\0';
        *kind = "other";
        return;
    }
    name[i] = '\0';
    *offset = (unsigned long)(fileoff + ip - begin);
    if ((i > 3 && name[0] == 'l' && name[1] == 'd' && name[2] == '-') ||
        mcp_matches(name, "ld-linux-x86-64.so.2")) {
        *kind = "loader";
    } else if (mcp_matches(name, "mcp-chromium-audit-probe.so")) {
        *kind = "audit";
    } else if (mcp_matches(name, "chrome-headless-shell")) {
        /* Only the official fixed Chromium binary is given this role;
         * provenance still requires an independent loader role match. */
        *kind = "browser";
    } else {
        *kind = "file";
    }
}

static void mcp_audit_lookup_map(uintptr_t ip, const char **kind,
                                 char name[96], unsigned long *offset) {
    char chunk[1024], line[512];
    int fd = open("/proc/self/maps", O_RDONLY | O_CLOEXEC);
    size_t length = 0;
    unsigned read_total = 0;
    int matched = 0, oversized = 0;
    if (fd < 0) {
        *kind = "denied";
        return;
    }
    while (read_total < 131072u && !matched) {
        ssize_t got = read(fd, chunk, sizeof(chunk)), i;
        if (got <= 0) { break; }
        read_total += (unsigned)got;
        for (i = 0; i < got && !matched; ++i) {
            if (chunk[i] == '\n') {
                line[length] = '\0';
                if (!oversized) {
                    mcp_match_map_line(line, ip, kind, name, offset, &matched);
                }
                oversized = 0;
                length = 0;
            } else if (length < sizeof(line) - 1) {
                line[length++] = chunk[i];
            } else {
                oversized = 1;
            }
        }
    }
    (void)close(fd);
}

#endif
