/* Research-only fixed classifier and resource bucket checks. */
#define main guest_capture_program
#include "../../scripts/qemu-guest-cdp-screenshot.c"
#undef main
#include <assert.h>
int main(void) {
    assert(!strcmp(browser_log_class("private-example URL"),"none"));
    assert(!strcmp(browser_log_class("GPU process exited unexpectedly"),"gpu"));
    assert(!strcmp(browser_log_class("Renderer process crashed"),"renderer"));
    assert(!strcmp(browser_log_class("Out of memory"),"memory"));
    assert(!strcmp(browser_log_class("No space left on device"),"storage"));
    assert(!strcmp(resource_bucket(0,0),"unknown"));
    assert(!strcmp(resource_bucket(16383,1),"lt16m"));
    assert(!strcmp(resource_bucket(16384,1),"16to64m"));
    assert(!strcmp(resource_bucket(65536,1),"64to256m"));
    assert(!strcmp(resource_bucket(262144,1),"ge256m"));
    page_evidence=DOC_NAV_ACK|DOC_COMMIT|DOC_DOM;
    assert(!external_document_ready());
    page_evidence|=DOC_LOAD;
    assert(!external_document_ready());
    page_evidence|=DOC_CONTENTFUL_PAINT;
    assert(external_document_ready());
    page_evidence|=DOC_NAV_ERROR;
    assert(!external_document_ready());
    puts("GUEST_HEALTH_CLASSIFIER_PASS");
    return 0;
}
