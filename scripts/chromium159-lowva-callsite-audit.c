// Diagnostic-only prebuilt Chromium memory-map audit; never modifies returned pointers.
// Compile tiny LD_PRELOAD library, not Chromium. No user pages, no binary logs, no payloads.
#define _GNU_SOURCE
#define _LARGEFILE64_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <inttypes.h>
#include <stdarg.h>
#include <stdatomic.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>
#include <sys/mman.h>
#include <sys/syscall.h>
#include <unistd.h>

#define THRESHOLD ((size_t)64 * 1024 * 1024)
#define MAX_EVENTS 48
static _Atomic unsigned emitted;
static __thread int inside;

static void audit_event(const char *action, void *caller,
                        size_t length, int prot, int flags, int code) {
  if (inside || length < THRESHOLD) return;
  inside = 1;
  unsigned index = atomic_fetch_add(&emitted, 1);
  if (index < MAX_EVENTS) {
    Dl_info info = {0};
    const char *obj = "unknown";
    uintptr_t offset = 0;
    if (dladdr(caller, &info) && info.dli_fbase) {
      const char *filename = info.dli_fname;
      if (filename && (strstr(filename, "chrome-headless-shell") ||
                       strstr(filename, "/headless-shell")))
        obj = "chromium";
      else if (filename && strstr(filename, "libc.so"))
        obj = "libc";
      else if (filename && strstr(filename, "libwindow"))
        obj = "shim";
      else
        obj = "other";
      offset = (uintptr_t)caller - (uintptr_t)info.dli_fbase;
    }
    char line[240];
    int written = snprintf(line, sizeof(line),
      "lowva_audit event=%s mib=%zu prot=%d flags=0x%x outcome=%d "
      "caller=%s offset=0x%" PRIxPTR "\n",
      action, length / 1048576, prot, flags, code, obj, offset);
    if (written > 0 && (size_t)written < sizeof(line))
      syscall(SYS_write, 2, line, (size_t)written);
  }
  inside = 0;
}

static void *forward_mmap(void *hint, size_t length, int prot, int flags,
                          int fd, off_t off, void *caller) {
  void *p = (void *)syscall(SYS_mmap, hint, length, prot, flags, fd, off);
  int saved = errno;
  audit_event("mmap", caller, length, prot, flags,
              p == MAP_FAILED ? saved : 0);
  errno = saved;
  return p;
}
void *mmap(void *hint, size_t length, int prot, int flags, int fd, off_t off) {
  return forward_mmap(hint, length, prot, flags, fd, off,
                      __builtin_return_address(0));
}
void *mmap64(void *hint, size_t length, int prot, int flags,
             int fd, off64_t off) {
  return forward_mmap(hint, length, prot, flags, fd, (off_t)off,
                      __builtin_return_address(0));
}
int mprotect(void *ptr, size_t length, int prot) {
  void *caller = __builtin_return_address(0);
  int rc = (int)syscall(SYS_mprotect, ptr, length, prot);
  int saved = errno;
  audit_event("mprotect", caller, length, prot, 0, rc == 0 ? 0 : saved);
  errno = saved;
  return rc;
}
int munmap(void *ptr, size_t length) {
  void *caller = __builtin_return_address(0);
  int rc = (int)syscall(SYS_munmap, ptr, length);
  int saved = errno;
  audit_event("munmap", caller, length, 0, 0, rc == 0 ? 0 : saved);
  errno = saved;
  return rc;
}
