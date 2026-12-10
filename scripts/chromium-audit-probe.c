/*
 * Minimal GNU ld.so audit module for a single, diagnostic-only Chromium
 * --version launch after a normal startup failure. LD_AUDIT / --audit is
 * NEVER set for WordPress, production page raster or other executables.
 *
 * The module installs a SIGTRAP handler before dependent ELF constructors,
 * tracks the mapped PT_LOAD intervals via GNU la_objopen, and writes only
 * a bounded ELF basename and post-trap virtual offset to private stderr.
 * No ptrace, network, external processes, stack dumps, absolute addresses,
 * filesystem traversal or browser sandbox switches.
 *
 * GNU loader audit may change startup behavior: results are diagnostic,
 * NOT definitive proof of the uninstrumented process's fault instruction.
 */
#define _GNU_SOURCE
#include <elf.h>
#include <link.h>
#include <signal.h>
#include <stdint.h>
#include <string.h>
#include <sys/ucontext.h>
#include <unistd.h>
#include "chromium-audit-milestones.h"

#if !defined(__linux__) || !defined(__x86_64__)
#error "GNU audit RIP diagnostics require Linux x86_64"
#endif

struct mapped_image {
    uintptr_t begin;
    uintptr_t end;
    uintptr_t load_bias;
    char name[96];
};

static struct mapped_image images[128];
static volatile sig_atomic_t image_count;

static char *append_text(char *dst, const char *text) {
    while (*text) {
        *dst++ = *text++;
    }
    return dst;
}

static char *append_hex(char *dst, unsigned long value) {
    static const char digits[] = "0123456789abcdef";
    int n, emitted = 0;
    for (n = (int)(sizeof(value) * 2) - 1; n >= 0; --n) {
        unsigned nibble = (unsigned)((value >> (n * 4)) & 15ul);
        if (nibble || emitted || !n) {
            *dst++ = digits[nibble];
            emitted = 1;
        }
    }
    return dst;
}

static void record_trap(int signum, siginfo_t *signal_info, void *context) {
    char message[768];
    char *end = message;
    const char *name = "unknown";
    unsigned long vma = 0;
    unsigned i;
    uintptr_t ip = (uintptr_t)((ucontext_t *)context)->uc_mcontext.gregs[REG_RIP];
    (void)signum;

    for (i = 0; i < (unsigned)image_count && i < 128; ++i) {
        if (ip >= images[i].begin && ip < images[i].end) {
            name = images[i].name;
            vma = (unsigned long)(ip - images[i].load_bias);
            break;
        }
    }
    const char *signal_kind = "other";
    const char *last_registered = "none";
    if (signal_info) {
        if (signal_info->si_code == SI_KERNEL) {
            signal_kind = "kernel";
        } else if (signal_info->si_code == TRAP_BRKPT) {
            signal_kind = "breakpoint";
        } else if (signal_info->si_code == TRAP_TRACE) {
            signal_kind = "single_step";
        } else if (signal_info->si_code == SI_USER) {
            signal_kind = "user";
        }
    }
    if (image_count > 0 && image_count <= 128) {
        last_registered = images[image_count - 1].name;
    }
    /* Last 24 in-memory audit events, emitted only if SIGTRAP occurs. */
    {
        unsigned total = (unsigned)mcp_audit_event_count;
        unsigned start = total > MCP_AUDIT_EVENT_LIMIT
            ? total - MCP_AUDIT_EVENT_LIMIT : 0;
        unsigned event;
        for (event = start; event < total; ++event) {
            unsigned index = event % MCP_AUDIT_EVENT_LIMIT;
            char entry[180], *finish = entry;
            ssize_t written;
            finish = append_text(finish, "MCPSTEP4 ");
            finish = append_hex(finish, event);
            *finish++ = ' ';
            finish = append_text(finish, mcp_audit_events[index].phase);
            *finish++ = ' ';
            finish = append_text(finish, mcp_audit_events[index].image);
            *finish++ = '\n';
            written = write(STDERR_FILENO, entry, (size_t)(finish - entry));
            if (written < 0) { _exit(80); }
        }
    }
    const char *map_kind = "unmatched";
    char map_image[96] = "unknown";
    unsigned long map_offset = 0;
    mcp_audit_lookup_map(ip, &map_kind, map_image, &map_offset);
    end = append_text(end, "MCPFAULT4 trap ");
    end = append_text(end, name);
    *end++ = ' ';
    end = append_hex(end, vma);
    *end++ = ' ';
    end = append_text(end, signal_kind);
    *end++ = ' ';
    end = append_hex(end, (unsigned long)image_count);
    *end++ = ' ';
    end = append_text(end, last_registered);
    *end++ = ' ';
    end = append_text(end, map_kind);
    *end++ = ' ';
    end = append_text(end, map_image);
    *end++ = ' ';
    end = append_hex(end, map_offset);
    *end++ = ' ';
    end = append_text(end, mcp_audit_preinit_seen ? "preinit" : "before_preinit");
    *end++ = '\n';
    /* write and _exit are async-signal-safe; no malloc/dlopen/stdio here. */
    ssize_t written = write(STDERR_FILENO, message, (size_t)(end - message));
    if (written < 0) {
        _exit(80);
    }
    _exit(79);
}

unsigned int la_version(unsigned int version) {
    struct sigaction action;
    (void)version;
    memset(&action, 0, sizeof(action));
    action.sa_sigaction = record_trap;
    action.sa_flags = SA_SIGINFO | SA_RESETHAND;
    sigemptyset(&action.sa_mask);
    (void)sigaction(SIGTRAP, &action, NULL);
    mcp_audit_remember("handler", "installed");
    return LAV_CURRENT;
}

/* Called by GNU ld.so while objects are loaded, before the constructors.
 * We return zero: no PLT/interposition auditing, no symbol rewriting. */
unsigned int la_objopen(struct link_map *map, Lmid_t namespace_id, uintptr_t *cookie) {
    uintptr_t bias = (uintptr_t)map->l_addr;
    uintptr_t first = (uintptr_t)-1, last = 0;
    const unsigned char *header = (const unsigned char *)bias;
    const Elf64_Ehdr *elf;
    const Elf64_Phdr *ph;
    const char *base_name;
    size_t length;
    unsigned n;
    (void)cookie;

    if (image_count >= 128 || bias < 4096 ||
        memcmp(header, ELFMAG, SELFMAG) != 0 ||
        header[EI_CLASS] != ELFCLASS64) {
        return 0;
    }
    elf = (const Elf64_Ehdr *)header;
    if (elf->e_phnum > 128 || elf->e_phentsize != sizeof(Elf64_Phdr)) {
        return 0;
    }
    ph = (const Elf64_Phdr *)(bias + elf->e_phoff);
    for (n = 0; n < elf->e_phnum; ++n) {
        uintptr_t segment_begin, segment_end;
        if (ph[n].p_type != PT_LOAD) {
            continue;
        }
        segment_begin = bias + (uintptr_t)ph[n].p_vaddr;
        segment_end = segment_begin + (uintptr_t)ph[n].p_memsz;
        if (segment_begin < first) {
            first = segment_begin;
        }
        if (segment_end > last) {
            last = segment_end;
        }
    }
    if (first >= last || !map->l_name) {
        return 0;
    }
    /*
     * With an explicitly invoked private GNU interpreter the program's
     * link_map has an EMPTY l_name. Formerly we discarded that ELF object,
     * so Chromium's own code was not in the tracked PT_LOAD ranges and
     * the signal appeared as captured_unmapped. Main-program is a fixed
     * role label, never a user path or an arbitrary audit module name.
     * Require PIE ET_DYN: base address must point to a mapped ELF header.
     */
    if (!*map->l_name) {
        if (namespace_id != LM_ID_BASE || elf->e_type != ET_DYN) {
            return 0;
        }
        base_name = "main-program";
    } else {
        base_name = strrchr(map->l_name, '/');
        base_name = base_name ? base_name + 1 : map->l_name;
    }
    length = strlen(base_name);
    if (!length || length >= sizeof(images[0].name)) {
        return 0;
    }
    images[image_count].begin = first;
    images[image_count].end = last;
    images[image_count].load_bias = bias;
    memcpy(images[image_count].name, base_name, length + 1);
    ++image_count;
    mcp_audit_remember("objopen", base_name);
    return 0;
}

/* Loader activity milestones are not constructor execution proofs. */
void la_activity(uintptr_t *cookie, unsigned int flag) {
    (void)cookie;
    if (flag == LA_ACT_ADD) {
        mcp_audit_remember("activity", "add");
    } else if (flag == LA_ACT_CONSISTENT) {
        mcp_audit_remember("activity", "consistent");
    } else if (flag == LA_ACT_DELETE) {
        mcp_audit_remember("activity", "delete");
    }
}
void la_preinit(uintptr_t *cookie) {
    (void)cookie;
    mcp_audit_preinit_seen = 1;
    mcp_audit_remember("preinit", "reached");
}
