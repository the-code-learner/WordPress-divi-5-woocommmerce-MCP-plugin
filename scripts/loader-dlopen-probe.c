/*
 * Deliberately minimal offline Chromium dependency constructor probe.
 * Built ONLY by the official Linux release job. No network, URLs, files,
 * filesystem traversal, shell, or Chromium sandbox controls are accepted.
 * The only input selects one of five immutable SONAME strings.
 */
#include <dlfcn.h>
#include <string.h>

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
    for (i = 0; i < sizeof(targets) / sizeof(targets[0]); ++i) {
        if (strcmp(argv[1], targets[i].selector) == 0) {
            /* The calling loader supplies the trusted, verified library path. */
            void *handle = dlopen(targets[i].soname, RTLD_NOW | RTLD_LOCAL);
            return handle != NULL ? 0 : 65;
        }
    }
    return 64;
}
