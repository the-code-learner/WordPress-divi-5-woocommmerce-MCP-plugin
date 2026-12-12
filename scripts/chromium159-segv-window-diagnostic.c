// RESEARCH ONLY: intentionally non-transparent mmap substitution for an unmodified Chromium.
// A 64-KiB disk window cannot satisfy arbitrary native pointers into a 32-GiB mapping.
// Never install on WordPress, or distribute the shim as a general mmap replacement.
#define _GNU_SOURCE
#define _LARGEFILE64_SOURCE
#include <errno.h>
#include <dlfcn.h>
#include <fcntl.h>
#include <pthread.h>
#include <stdatomic.h>
#include <stddef.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/mman.h>
#include <sys/syscall.h>
#include <unistd.h>
#define WINDOW ((size_t)65536)
#define LARGE ((size_t)1073741824)
#define MAX_ENTRIES 64
struct entry { void *base; size_t requested; int fd; };
static struct entry table[MAX_ENTRIES];
static pthread_mutex_t lock = PTHREAD_MUTEX_INITIALIZER;
static _Atomic unsigned reports;
static int mode(void) {
  const char *s = getenv("DIVI_LOVA_WINDOW_MODE");
  return s && strcmp(s, "window") == 0 ? 2 :
         s && strcmp(s, "audit") == 0 ? 1 : 0;
}
static void record(const char *event, size_t requested, int code) {
  if (atomic_fetch_add(&reports, 1) > 16) return;
  char s[170];
  int n = snprintf(s, sizeof(s),
       "divi_window_event=%s requested_mib=%zu result=%d\n",
       event, requested / 1048576, code);
  if (n > 0) syscall(SYS_write, 2, s, (size_t)n);
}

static void record_window_base(void *base, size_t logical, void *caller) {
  // Absolute ASLR addresses are ephemeral ONLY. Persist sanitized module-relative
  // caller offsets, never raw pointers, in the bounded GitHub Actions artifact.
  unsigned number = atomic_fetch_add(&reports, 1);
  if (number >= 32) return;
  Dl_info info = {0};
  const char *module = "unknown";
  uintptr_t offset = 0;
  if (caller && dladdr(caller, &info) && info.dli_fbase &&
      info.dli_fname && strstr(info.dli_fname, "chrome-headless-shell")) {
    module = "chromium";
    offset = (uintptr_t)caller - (uintptr_t)info.dli_fbase;
  }
  char output[240];
  int n = snprintf(output, sizeof(output),
                   "divi_forensics_window base=0x%zx logical_mib=%zu native_kib=64 caller_module=%s caller_offset=0x%zx\n",
                   (size_t)(uintptr_t)base, logical / 1048576, module,
                   (size_t)offset);
  if (n > 0 && (size_t)n < sizeof(output))
    syscall(SYS_write, 2, output, (size_t)n);
}

static void *intercept(void *hint, size_t length, int prot, int flags,
                       int fd, off_t offset, void *caller) {
  int setting = mode();
  int eligible = length >= LARGE && prot == PROT_NONE &&
      (flags & MAP_ANONYMOUS) &&
      !(flags & (MAP_FIXED | MAP_FIXED_NOREPLACE));
  if (eligible && setting) record("large_reservation", length, setting);
  // Never allow fixed remaps into an advertised-but-unmapped fake region.
  if (setting == 2 && (flags & (MAP_FIXED | MAP_FIXED_NOREPLACE))) {
    uintptr_t x = (uintptr_t)hint;
    pthread_mutex_lock(&lock);
    for (int i = 0; i < MAX_ENTRIES; i++) if (table[i].base) {
      uintptr_t base = (uintptr_t)table[i].base;
      if (x >= base && x - base < table[i].requested) {
        pthread_mutex_unlock(&lock);
        record("fixed_pointer_denied", length, 0);
        errno = ENOMEM; return MAP_FAILED;
      }
    }
    pthread_mutex_unlock(&lock);
  }
  if (!eligible || setting != 2)
    return (void *)syscall(SYS_mmap, hint, length, prot, flags, fd, offset);
  // A sparse file only; it does not reserve the requested native VA range.
  char fname[] = "/tmp/divi-window-check-XXXXXX";
  int backing = mkstemp(fname);
  if (backing < 0)
    return (void *)syscall(SYS_mmap, hint, length, prot, flags, fd, offset);
  unlink(fname);
  if (ftruncate(backing, (off_t)length) != 0) {
    close(backing);
    return (void *)syscall(SYS_mmap, hint, length, prot, flags, fd, offset);
  }
  void *p = (void *)syscall(SYS_mmap, NULL, WINDOW, prot, MAP_SHARED, backing, 0);
  if (p == MAP_FAILED) {
    close(backing);
    return (void *)syscall(SYS_mmap, hint, length, prot, flags, fd, offset);
  }
  pthread_mutex_lock(&lock);
  int slot = -1;
  for (int i = 0; i < MAX_ENTRIES; i++)
    if (!table[i].base) { slot = i; break; }
  if (slot >= 0) {
    table[slot].base = p;
    table[slot].requested = length;
    table[slot].fd = backing;
  }
  pthread_mutex_unlock(&lock);
  if (slot < 0) {
    syscall(SYS_munmap, p, WINDOW); close(backing);
    errno = ENOMEM; return MAP_FAILED;
  }
  record("virtual_window", length, 1);
  record_window_base(p, length, caller);
  return p;
}
void *mmap(void *hint, size_t length, int prot, int flags,
           int fd, off_t offset) {
  return intercept(hint, length, prot, flags, fd, offset,
                   __builtin_return_address(0));
}
void *mmap64(void *hint, size_t length, int prot, int flags,
             int fd, off64_t offset) {
  return intercept(hint, length, prot, flags, fd, (off_t)offset,
                   __builtin_return_address(0));
}
int munmap(void *ptr, size_t length) {
  int backing = -1;
  pthread_mutex_lock(&lock);
  for (int i = 0; i < MAX_ENTRIES; i++) if (table[i].base == ptr) {
    if (table[i].requested == length || length == WINDOW) {
      backing = table[i].fd;
      table[i].base = NULL;
      table[i].requested = 0;
    }
    break;
  }
  pthread_mutex_unlock(&lock);
  if (backing >= 0) {
    int rc = (int)syscall(SYS_munmap, ptr, WINDOW);
    close(backing);
    return rc;
  }
  return (int)syscall(SYS_munmap, ptr, length);
}
int mprotect(void *ptr, size_t length, int prot) {
  if (mode() == 2) {
    pthread_mutex_lock(&lock);
    uintptr_t x = (uintptr_t)ptr;
    for (int i = 0; i < MAX_ENTRIES; i++) if (table[i].base) {
      uintptr_t base = (uintptr_t)table[i].base;
      if (x >= base && x - base < table[i].requested &&
          (x - base >= WINDOW || length > WINDOW - (x - base))) {
        pthread_mutex_unlock(&lock);
        errno = ENOMEM; return -1;
      }
    }
    pthread_mutex_unlock(&lock);
  }
  return (int)syscall(SYS_mprotect, ptr, length, prot);
}
