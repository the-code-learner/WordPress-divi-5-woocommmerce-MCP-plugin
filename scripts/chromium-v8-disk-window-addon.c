// Offline, single-thread research: expose one fixed 64 KiB mmap window as a
// real JavaScript Uint8Array backed by a sparse 1/8/32 GiB file.
// NOT a transparent malloc replacement or a V8 heap allocator. NEVER deploy.
#define _GNU_SOURCE
#define _FILE_OFFSET_BITS 64
#include <errno.h>
#include <fcntl.h>
#include <inttypes.h>
#include <node_api.h>
#include <stdbool.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/mman.h>
#include <sys/stat.h>
#include <sys/types.h>
#include <unistd.h>

#define WINDOW (64U * 1024U)
#define GIB UINT64_C(1073741824)
static int arena_fd = -1;
static void *arena_window = NULL;
static uint64_t arena_size = 0;
static napi_ref active_buffer = NULL;

#define NAPI_CALL(env, expr) do { \
  napi_status _st = (expr); \
  if (_st != napi_ok) { \
    const napi_extended_error_info *_info = NULL; \
    napi_get_last_error_info((env), &_info); \
    napi_throw_error((env), "NAPI", _info && _info->error_message ? _info->error_message : #expr); \
    return NULL; \
  } \
} while (0)

static napi_value error(napi_env env, const char *msg) {
  napi_throw_error(env, "PAGER", msg);
  return NULL;
}
static void noop_finalize(napi_env env, void *data, void *hint) {
  (void)env; (void)data; (void)hint;
  // This singleton owns the mmap; JS Buffer finalization never unmaps it.
}
static napi_status detach_active(napi_env env) {
  if (!active_buffer) return napi_ok;
  napi_value buffer;
  napi_status status = napi_get_reference_value(env, active_buffer, &buffer);
  if (status != napi_ok) return status;
  status = napi_detach_arraybuffer(env, buffer);
  if (status != napi_ok) return status;
  status = napi_delete_reference(env, active_buffer);
  if (status == napi_ok) active_buffer = NULL;
  return status;
}

static napi_value OpenArena(napi_env env, napi_callback_info info) {
  if (arena_fd != -1) return error(env, "Arena already open");
  size_t count = 1;
  napi_value arg;
  NAPI_CALL(env, napi_get_cb_info(env, info, &count, &arg, NULL, NULL));
  if (count != 1) return error(env, "Expected logical size in GiB");
  uint32_t size_gib = 0;
  NAPI_CALL(env, napi_get_value_uint32(env, arg, &size_gib));
  if (size_gib != 1 && size_gib != 8 && size_gib != 32)
    return error(env, "Expected 1, 8, or 32 GiB");
  char path[] = "/tmp/divi-v8-pager-XXXXXX";
  int fd = mkstemp(path);
  if (fd < 0) return error(env, "mkstemp failed");
  if (unlink(path) != 0) { close(fd); return error(env, "unlink failed"); }
  uint64_t logical_bytes = (uint64_t)size_gib * GIB;
  if (ftruncate(fd, (off_t)logical_bytes) != 0) {
    close(fd); return error(env, "sparse ftruncate failed");
  }
  void *window = mmap(NULL, WINDOW, PROT_READ | PROT_WRITE, MAP_SHARED, fd, 0);
  if (window == MAP_FAILED) { close(fd); return error(env, "initial mmap failed"); }
  arena_fd = fd; arena_window = window; arena_size = logical_bytes;
  napi_value result;
  NAPI_CALL(env, napi_get_boolean(env, true, &result));
  return result;
}

static napi_value ViewWindow(napi_env env, napi_callback_info info) {
  if (arena_fd < 0) return error(env, "Arena not open");
  size_t count = 1;
  napi_value arg;
  NAPI_CALL(env, napi_get_cb_info(env, info, &count, &arg, NULL, NULL));
  if (count != 1) return error(env, "Expected BigInt logical offset");
  uint64_t offset = 0;
  bool lossless = false;
  NAPI_CALL(env, napi_get_value_bigint_uint64(env, arg, &offset, &lossless));
  if (!lossless || (offset % WINDOW) != 0 || offset > arena_size - WINDOW)
    return error(env, "Invalid logical window offset");
  // IMPORTANT: after this, old JS TypedArray views have length zero.
  NAPI_CALL(env, detach_active(env));
  if (msync(arena_window, WINDOW, MS_SYNC) != 0)
    return error(env, "msync before remap failed");
  // MAP_FIXED touches ONLY our already-reserved VMA, not arbitrary memory.
  void *mapped = mmap(arena_window, WINDOW, PROT_READ | PROT_WRITE,
                      MAP_SHARED | MAP_FIXED, arena_fd, (off_t)offset);
  if (mapped != arena_window) {
    arena_window = NULL;
    return error(env, "fixed remap failed");
  }
  napi_value ab, typed;
  NAPI_CALL(env, napi_create_external_arraybuffer(env, arena_window, WINDOW,
                                                  noop_finalize, NULL, &ab));
  NAPI_CALL(env, napi_create_reference(env, ab, 1, &active_buffer));
  NAPI_CALL(env, napi_create_typedarray(env, napi_uint8_array, WINDOW, ab, 0, &typed));
  return typed;
}

static napi_value DirectReservation(napi_env env, napi_callback_info info) {
  (void)info;
  if (arena_fd < 0) return error(env, "Arena not open");
  errno = 0;
  void *p = mmap(NULL, (size_t)arena_size, PROT_NONE,
                 MAP_PRIVATE | MAP_ANONYMOUS | MAP_NORESERVE, -1, 0);
  int saved = errno;
  if (p != MAP_FAILED) munmap(p, (size_t)arena_size);
  napi_value val;
  NAPI_CALL(env, napi_get_boolean(env, p == MAP_FAILED && saved == ENOMEM, &val));
  return val;
}

static napi_value Stats(napi_env env, napi_callback_info info) {
  (void)info;
  if (arena_fd < 0) return error(env, "Arena not open");
  struct stat st;
  if (fstat(arena_fd, &st) != 0) return error(env, "fstat failed");
  FILE *fp = fopen("/proc/self/status", "r");
  if (!fp) return error(env, "proc status failed");
  char line[256];
  uint64_t vm_kib = 0;
  while (fgets(line, sizeof(line), fp)) {
    if (sscanf(line, "VmSize: %" SCNu64 " kB", &vm_kib) == 1) break;
  }
  fclose(fp);
  napi_value obj, val;
  NAPI_CALL(env, napi_create_object(env, &obj));
  NAPI_CALL(env, napi_create_double(env, (double)vm_kib, &val));
  NAPI_CALL(env, napi_set_named_property(env, obj, "vmKiB", val));
  NAPI_CALL(env, napi_create_double(env, (double)st.st_blocks / 2.0, &val));
  NAPI_CALL(env, napi_set_named_property(env, obj, "diskBlocksKiB", val));
  NAPI_CALL(env, napi_create_double(env, (double)arena_size / (double)GIB, &val));
  NAPI_CALL(env, napi_set_named_property(env, obj, "logicalGiB", val));
  NAPI_CALL(env, napi_create_uint32(env, WINDOW / 1024, &val));
  NAPI_CALL(env, napi_set_named_property(env, obj, "windowKiB", val));
  return obj;
}
static napi_value CloseArena(napi_env env, napi_callback_info info) {
  (void)info;
  if (arena_fd < 0) return error(env, "Arena not open");
  NAPI_CALL(env, detach_active(env));
  if (!arena_window || msync(arena_window, WINDOW, MS_SYNC) != 0)
    return error(env, "msync on close failed");
  if (munmap(arena_window, WINDOW) != 0) return error(env, "munmap failed");
  close(arena_fd);
  arena_fd = -1; arena_size = 0; arena_window = NULL;
  napi_value result;
  NAPI_CALL(env, napi_get_undefined(env, &result));
  return result;
}
static napi_value Init(napi_env env, napi_value exports) {
  napi_property_descriptor props[] = {
    {"open", NULL, OpenArena, NULL, NULL, NULL, napi_default, NULL},
    {"view", NULL, ViewWindow, NULL, NULL, NULL, napi_default, NULL},
    {"directReservationFails", NULL, DirectReservation, NULL, NULL, NULL, napi_default, NULL},
    {"stats", NULL, Stats, NULL, NULL, NULL, napi_default, NULL},
    {"close", NULL, CloseArena, NULL, NULL, NULL, napi_default, NULL}
  };
  NAPI_CALL(env, napi_define_properties(env, exports, 5, props));
  return exports;
}
NAPI_MODULE(NODE_GYP_MODULE_NAME, Init)
