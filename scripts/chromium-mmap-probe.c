/*
 * Diagnostic-only mmap/mmap64 interposer: ONE fixed Chromium --version run.
 * GNU ld.so --preload does not propagate to exec'd children. No user arguments,
 * pointers, file names, URLs, resource lengths or unredacted errno are logged.
 * Exported calls only: hidden glibc calls and direct syscalls remain invisible.
 */
#define _GNU_SOURCE
#include <errno.h>
#include <stddef.h>
#include <stdint.h>
#include <sys/mman.h>
#include <sys/syscall.h>
#include <unistd.h>

#if !defined(__linux__) || !defined(__x86_64__)
#error "mmap diagnostic only supports Linux x86_64"
#endif

static unsigned int observations;

static const char *bucket(size_t length) {
    if (length == UINT64_C(0x800000000)) return "exact32g";
    if (length == UINT64_C(0x400000000)) return "exact16g";
    if (length == UINT64_C(0x10000000)) return "exact256m";
    if (length >= UINT64_C(0x800000000)) return "ge32g";
    if (length >= UINT64_C(0x400000000)) return "16to32g";
    if (length >= UINT64_C(0x10000000)) return "256mto16g";
    return NULL;
}

static const char *outcome(void *mapped, int error) {
    if (mapped != MAP_FAILED) return "ok";
    if (error == ENOMEM) return "enomem";
    if (error == EACCES || error == EPERM) return "denied";
    if (error == EINVAL) return "einval";
    return "other";
}

static void emit(const char *source, size_t length, void *mapped, int saved_errno) {
    const char *size = bucket(length);
    char line[96];
    size_t i = 0;
    const char *pieces[6] = {"MCPMMAP1 ", source, " ", size, " ", outcome(mapped, saved_errno)};
    unsigned int j;
    if (!size || __atomic_fetch_add(&observations, 1u, __ATOMIC_RELAXED) >= 48u) return;
    for (j = 0; j < 6; ++j) {
        const char *p = pieces[j];
        while (*p && i < sizeof(line) - 2) line[i++] = *p++;
    }
    line[i++] = '\n';
    ssize_t sent = write(STDERR_FILENO, line, i);
    if (sent < 0) return;
}

__attribute__((constructor)) static void diagnostic_ready(void) {
    static const char message[] = "MCPMMAP1 ready\n";
    ssize_t sent = write(STDERR_FILENO, message, sizeof(message) - 1);
    if (sent < 0) return;
}

void *mmap(void *address, size_t length, int prot, int flags, int fd, off_t offset) {
    void *result = (void *)syscall(SYS_mmap, address, length, prot, flags, fd, offset);
    int saved = errno;
    emit("mmap", length, result, saved);
    errno = saved;
    return result;
}

void *mmap64(void *address, size_t length, int prot, int flags, int fd, off64_t offset) {
    void *result = (void *)syscall(SYS_mmap, address, length, prot, flags, fd, offset);
    int saved = errno;
    emit("mmap64", length, result, saved);
    errno = saved;
    return result;
}
