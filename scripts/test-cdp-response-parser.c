/* Standalone parser regression, no browser or network. */
#define main capture_program_main
#include "qemu-guest-cdp-screenshot.c"
#undef main
#include <assert.h>

int main(void) {
    assert(response_id("{\"id\":5,\"result\":{\"data\":\"png\"}}",5));
    assert(response_id("{\"result\":{\"id\":4},\"id\":5}",5));
    assert(!response_id("{\"method\":\"Page.event\",\"params\":{\"id\":5}}",5));
    assert(!response_id("{\"id\":50}",5));
    assert(!response_id("{\"id\":5.5}",5));
    assert(!response_id("{\"id\":\"5\"}",5));
    assert(!response_id("{\"method\":\"\\\"id\\\":5\"}",5));
    assert(!top_level_field("{\"id\":5,\"result\":{\"error\":\"nested\"}}","error"));
    assert(top_level_field("{\"id\":5,\"error\":{\"code\":-1}}","error"));
#ifdef MCP_CAPTURE_ADAPTIVE_DRAIN
    strcpy(navigation_loader, "new-loader");
    observe_load("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"name\":\"load\",\"loaderId\":\"old-loader\"}}");
    assert(!navigation_loaded());
    observe_load("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"name\":\"DOMContentLoaded\",\"loaderId\":\"new-loader\"}}");
    assert(!navigation_loaded());
    observe_load("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"name\":\"load\",\"loaderId\":\"new-loader\"}}");
    assert(navigation_loaded());
    char id[81];
    assert(!loader_id("\"bad\\\\id\"", id));
    assert(!loader_id("\"\"", id));
#endif
    puts("CDP_TOP_LEVEL_RESPONSE_PARSER_PASS");
    return 0;
}
