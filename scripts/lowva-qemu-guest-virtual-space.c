// Diagnostic ONLY. Guest Linux reserves true 32-GiB virtual addresses
// while QEMU TCG host process stays within a 2/4-GiB RLIMIT_AS.
#define _GNU_SOURCE
#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>
#include <sys/mman.h>
#define GIB (1024ULL*1024ULL*1024ULL)
#define LEN (32ULL*GIB)
int main(int argc, char **argv) {
  setvbuf(stdout, NULL, _IONBF, 0);
  int control = argc == 2 && strcmp(argv[1], "--host-control") == 0;
  if (argc != 1 && !control) return 64;
  unsigned char *p = mmap(NULL, (size_t)LEN, PROT_NONE,
      MAP_PRIVATE|MAP_ANONYMOUS|MAP_NORESERVE, -1, 0);
  if (control) {
    if (p == MAP_FAILED && errno == ENOMEM) {
      puts("HOST_NATIVE_CONTROL_ENOMEM"); return 0;
    }
    puts("HOST_NATIVE_CONTROL_UNEXPECTED");
    if (p != MAP_FAILED) munmap(p, (size_t)LEN);
    return 2;
  }
  if (p == MAP_FAILED) { printf("GUEST_RESERVE_FAILED errno=%d\n", errno); return 1; }
  puts("GUEST_RESERVED_32_GIB");
  unsigned char *mid = p + 19ULL*GIB, *end = p + LEN - 4096;
  if (mprotect(p, 4096, PROT_READ|PROT_WRITE) ||
      mprotect(mid, 4096, PROT_READ|PROT_WRITE) ||
      mprotect(end, 4096, PROT_READ|PROT_WRITE)) {
    puts("GUEST_MPROTECT_FAILED"); return 2;
  }
  mid[0] = 0x42; end[4095] = 0x5a;
  if (mid[0] != 0x42 || end[4095] != 0x5a) return 3;
  puts("GUEST_DISTANT_NATIVE_POINTERS_OK");
#if defined(__x86_64__)
  const unsigned char code[] = {0xb8,0x2a,0,0,0,0xc3}; // mov eax,42; ret
  memcpy(p, code, sizeof(code));
  if (mprotect(p, 4096, PROT_READ|PROT_EXEC)) return 4;
  int (*call)(void) = (int (*)(void))(uintptr_t)p;
  if (call() != 42) return 5;
  puts("GUEST_EXECUTABLE_POINTER_OK");
#else
  return 65;
#endif
  if (munmap(p, (size_t)LEN)) return 6;
  puts("GUEST_VA_PROBE_PASS");
  return 0;
}
