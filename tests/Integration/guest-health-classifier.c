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
    external_capture=1;
    observe_page_event("{\"method\":\"Network.requestWillBeSent\",\"params\":{\"request\":{\"url\":\"http://10.0.2.100:8080/screen.js\"}}}");
    observe_page_event("{\"method\":\"Network.requestWillBeSent\",\"params\":{\"request\":{\"url\":\"https://example.test/secret?token=private\"}}}");
    observe_page_event("{\"method\":\"Network.loadingFailed\",\"params\":{\"type\":\"Script\",\"errorText\":\"private\"}}");
    observe_page_event("{\"method\":\"Network.loadingFailed\",\"params\":{\"type\":\"Media\",\"canceled\":true}}");
    observe_page_event("{\"method\":\"Network.responseReceived\",\"params\":{\"response\":{\"status\":403}}}");
    observe_page_event("{\"method\":\"Network.loadingFinished\",\"params\":{}}");
    assert(net_counts[NET_REQUEST]==2 && net_counts[NET_OTHER_ORIGIN]==1);
    assert(net_counts[NET_FAILED]==2 && net_counts[NET_SCRIPT_FAILED]==1 && net_counts[NET_MEDIA_FAILED]==1);
    assert(net_counts[NET_CANCELED]==1 && net_counts[NET_HTTP_ERROR]==1 && net_counts[NET_FINISHED]==1);
    external_capture=0;
    observe_page_event("{\"method\":\"Network.loadingFailed\",\"params\":{\"type\":\"Font\"}}");
    assert(net_counts[NET_FAILED]==2);
    net_counts[NET_REQUEST]=4096;
    net_increment(NET_REQUEST);
    assert(net_counts[NET_REQUEST]==4096);
    char value[192],target[2048];
    assert(fetch_token("\"interception-job-1.0\"",value,sizeof(value),1)==0);
    assert(!strcmp(value,"interception-job-1.0"));
    assert(fetch_token("\"invalid\\\"id\"",value,sizeof(value),1)!=0);
    assert(fetch_token("\"https://cdn.example.net/library?build=2026&format=js\"",target,sizeof(target),0)==0);
    assert(fetch_transport_url(target,value,sizeof(value))==1);
    assert(!strcmp(value,"http://10.0.2.100:8080/__mcp_public/https/cdn.example.net/library?build=2026&format=js"));
    assert(fetch_transport_url("http://cdn.example.net/styles?theme=dark",target,sizeof(target))==1);
    assert(!strcmp(target,"http://10.0.2.100:8080/__mcp_public/https/cdn.example.net/styles?theme=dark"));
    assert(fetch_transport_url("http://10.0.2.100:8080/",target,sizeof(target))==0);
    assert(fetch_transport_url("file:///etc/passwd",target,sizeof(target))==-1);
    assert(fetch_transport_url("https://cdn.example.net/x#fragment",target,sizeof(target))==-1);
    puts("GUEST_HEALTH_CLASSIFIER_PASS");
    return 0;
}
