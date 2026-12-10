/*
 * Diagnostic-only trusted loader test executable. The selectors are fixed
 * at build time; never receive a PID, filename, URL or unbounded size.
 * The address-space selector tests anonymous PROT_NONE mappings, unmaps
 * immediately and never writes to the mapped region (zero physical pages).
 */
#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>
#include <sys/mman.h>
#include <sys/resource.h>

static const char *limit_bucket(int resource, int hard) {
    struct rlimit limits;
    uint64_t value;
    if (getrlimit(resource, &limits) != 0) {
        return "error";
    }
    if ((hard ? limits.rlim_max : limits.rlim_cur) == RLIM_INFINITY) {
        return "unlimited";
    }
    value = (uint64_t)(hard ? limits.rlim_max : limits.rlim_cur);
    if (value < 0x10000000ULL) {
        return "under_256m";
    }
    if (value < 0x20000000ULL) {
        return "256m_to_512m";
    }
    if (value < 0x40000000ULL) {
        return "512m_to_1g";
    }
    if (value < 0x80000000ULL) {
        return "1g_to_2g";
    }
    if (value < 0x100000000ULL) {
        return "2g_to_4g";
    }
    if (value < 0x200000000ULL) {
        return "4g_to_8g";
    }
    if (value < 0x400000000ULL) {
        return "8g_to_16g";
    }
    if (value < 0x800000000ULL) {
        return "16g_to_32g";
    }
    if (value < 0x1000000000ULL) {
        return "32g_to_64g";
    }
    return "64g_plus";
}

/* Map no physical pages and drop the VMA immediately. Intentionally omit
 * MAP_NORESERVE, so flags match an ordinary PROT_NONE anonymous reserve.
 * This is not a Chromium allocation and cannot diagnose alignment failure. */
static const char *reserve_probe(size_t bytes) {
    void *p = mmap(NULL, bytes, PROT_NONE, MAP_PRIVATE | MAP_ANONYMOUS, -1, 0);
    int saved;
    if (p != MAP_FAILED) {
        if (munmap(p, bytes) != 0) {
            return "unmap_error";
        }
        return "ok";
    }
    saved = errno;
    if (saved == ENOMEM) {
        return "enomem";
    }
    if (saved == EPERM || saved == EACCES) {
        return "denied";
    }
    if (saved == EINVAL) {
        return "einval";
    }
    return "other";
}

static int address_space_probe(void) {
#if defined(__linux__) && defined(__x86_64__)
    const char *as_limit = limit_bucket(RLIMIT_AS, 0);
    const char *data_limit = limit_bucket(RLIMIT_DATA, 0);
    const char *r32 = reserve_probe((size_t)0x800000000ULL);
    const char *r16 = reserve_probe((size_t)0x400000000ULL);
    const char *r256 = reserve_probe((size_t)0x10000000ULL);

    /* Each reservation is no more than one kernel VMA and is immediately
     * unmapped before the next request. No raw limit, path or errno text. */
    printf("MCPMEM1 as %s data %s r32 %s r16 %s r256 %s rhard %s\n",
           as_limit, data_limit, r32, r16, r256, limit_bucket(RLIMIT_AS, 1));
    return 0;
#else
    puts("MCPMEM1 unsupported");
    return 0;
#endif
}

int main(int argc, char **argv) {
    static const struct {
        const char *selector;
        const char *soname;
    } targets[] = {
        { "gpg-error", "libgpg-error.so.0" },
        { "gcrypt", "libgcrypt.so.20" },
        { "glib", "libglib-2.0.so.0" },
        { "systemd", "libsystemd.so.0" },
        { "dbus", "libdbus-1.so.3" }
    };
    unsigned int i;

    if (argc != 2 || argv[1] == NULL) {
        return 64;
    }
    if (strcmp(argv[1], "address-space") == 0) {
        return address_space_probe();
    }
    for (i = 0; i < sizeof(targets) / sizeof(targets[0]); ++i) {
        if (strcmp(argv[1], targets[i].selector) == 0) {
            /* The calling loader supplies the trusted, verified library path. */
            void *handle = dlopen(targets[i].soname, RTLD_NOW | RTLD_LOCAL);
            return handle != NULL ? 0 : 65;
        }
    }
    return 64;
}
