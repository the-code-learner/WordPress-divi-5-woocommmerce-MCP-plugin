/* Protocol regression: local socketpair fixture, not a browser screenshot. */
#define MCP_CAPTURE_SHM_PROBE
#define MCP_CAPTURE_SCREENCAST
#define SCREENSHOT "fixture.png"
#define main capture_program_main
#include "qemu-guest-cdp-screenshot.c"
#undef main
#include <assert.h>
#include <sys/wait.h>

static void expect_request(int fd,int id) {
    unsigned char h[2],mask[4],ext[2];
    assert(exact_read(fd,h,2)==0);
    assert(h[0]==0x81 && (h[1]&0x80));
    size_t n=h[1]&127;
    if(n==126) {
        assert(exact_read(fd,ext,2)==0);
        n=((size_t)ext[0]<<8)|ext[1];
    }
    assert(n>0 && n<1024);
    assert(exact_read(fd,mask,4)==0);
    char body[1024];
    assert(exact_read(fd,body,n)==0);
    for(size_t i=0;i<n;++i) body[i]^=mask[i%4];
    body[n]=0;
    assert(response_id(body,id));
    assert(strstr(body,"HeadlessExperimental.beginFrame"));
    assert(strstr(body,"\"screenshot\"")!=NULL);
}

static void reply(int fd,int id,const char *result) {
    char body[512];
    int n=snprintf(body,sizeof(body),"{\"id\":%d,%s}",id,result);
    assert(n>0 && (size_t)n<sizeof(body));
    unsigned char h[4]={0x81,0,0,0};
    size_t len=2;
    if(n<126) h[1]=(unsigned char)n;
    else {h[1]=126;h[2]=(unsigned char)(n>>8);h[3]=(unsigned char)n;len=4;}
    assert(exact_send(fd,h,len)==0);
    assert(exact_send(fd,body,(size_t)n)==0);
}

static void serve(int fd,int mode) {
    const char *empty="\"result\":{\"hasDamage\":false}";
    const char *damage="\"result\":{\"hasDamage\":true}";
    const char *valid="\"result\":{\"hasDamage\":true,\"screenshotData\":\"iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL5sAAAAASUVORK5CYII=\"}";
    const char *invalid="\"result\":{\"hasDamage\":true,\"screenshotData\":\"AA==\"}";
    const char *error="\"error\":{\"code\":-32000,\"message\":\"fixture\"}";
    expect_request(fd,31);
    reply(fd,31,(mode==4||mode==5||mode==6||mode==7)?valid:empty);
    expect_request(fd,32);
    if(mode==4) reply(fd,32,empty); // first image remains valid without new damage
    else if(mode==5) reply(fd,32,error); // remove first image on failure
    else if(mode==6) reply(fd,32,valid); // newest valid image replaces first
    else if(mode==7) {
        reply(fd,32,damage); // newer damage invalidates first image
        for(int id=33;id<=36;++id) { expect_request(fd,id); reply(fd,id,empty); }
    } else {
        reply(fd,32,empty);
        expect_request(fd,33);
        if(mode==0) {
            reply(fd,33,empty); expect_request(fd,34); reply(fd,34,valid);
        } else if(mode==1) {
            reply(fd,33,empty);
            for(int id=34;id<=36;++id) {
                expect_request(fd,id);
                reply(fd,id,id==35?"\"result\":{\"hasDamage\":false,\"screenshotData\":\"\"}":empty);
            }
        } else if(mode==2) reply(fd,33,invalid);
        else reply(fd,33,error);
    }
    unsigned char extra;
    assert(recv(fd,&extra,1,0)==0);
}

static void run_case(int mode,int expected) {
    int pair[2],status;
    assert(socketpair(AF_UNIX,SOCK_STREAM,0,pair)==0);
    pid_t child=fork();
    assert(child>=0);
    if(child==0) {
        close(pair[0]);serve(pair[1],mode);close(pair[1]);_exit(0);
    }
    close(pair[1]);
    assert(capture_beginframe(pair[0],1,1)==expected);
    close(pair[0]);
    assert(waitpid(child,&status,0)==child && WIFEXITED(status) && WEXITSTATUS(status)==0);
    if(expected==0) {
        struct stat st;
        assert(stat(SCREENSHOT,&st)==0 && st.st_size>33);
        assert(unlink(SCREENSHOT)==0);
    } else {
        assert(access(SCREENSHOT,F_OK)!=0);
    }
    printf("BEGINFRAME_PROTOCOL_CASE_PASS mode=%d rc=%d\n",mode,expected);
}

static void page_evidence_case(void) {
    page_evidence=0;
    observe_page_event("{\"method\":\"Page.frameNavigated\",\"params\":{\"frame\":{\"url\":\"about:blank\"}}}");
    observe_page_event("{\"method\":\"Page.loadEventFired\"}");
    assert(page_evidence==0);
    observe_page_event("{\"method\":\"Page.frameNavigated\",\"params\":{\"frame\":{\"parentId\":\"child\",\"url\":\"http://10.0.2.100:8080/\"}}}");
    assert(page_evidence==0);
    observe_navigation_result("{\"result\":{\"errorText\":\"private value\"}}");
    assert(page_evidence==DOC_NAV_ERROR);
    page_evidence=0;
    observe_navigation_result("{\"result\":{\"frameId\":\"private value\"}}");
    observe_page_event("{\"method\":\"Page.frameNavigated\",\"params\":{\"frame\":{\"id\":\"root\",\"url\":\"http://10.0.2.100:8080/\"}}}");
    observe_page_event("{\"method\":\"Page.domContentEventFired\"}");
    observe_page_event("{\"method\":\"Page.loadEventFired\"}");
    observe_page_event("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"frameId\":\"child\",\"name\":\"firstPaint\"}}");
    assert(!(page_evidence&DOC_PAINT));
    observe_page_event("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"frameId\":\"root\",\"name\":\"firstPaint\"}}");
    observe_page_event("{\"method\":\"Page.lifecycleEvent\",\"params\":{\"frameId\":\"root\",\"name\":\"firstContentfulPaint\"}}");
    assert(page_evidence==(DOC_NAV_ACK|DOC_COMMIT|DOC_DOM|DOC_LOAD|DOC_PAINT|DOC_CONTENTFUL_PAINT));
    observe_page_event("{\"method\":\"Page.frameNavigated\",\"params\":{\"frame\":{\"id\":\"root\",\"url\":\"about:blank\"}}}");
    assert(page_evidence==DOC_NAV_ACK && root_frame_id[0]==0);
    puts("PAGE_EVIDENCE_ENUM_PASS");
}
static void page_height_limits(void) {
    unsigned int h=0;
    int truncated=0;
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":1834.2}}",390,844,6000,0,&h,&truncated) && h==1835 && !truncated);
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":100000}}",1366,768,6000,0,&h,&truncated) && h==6000 && truncated);
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":6000}}",390,844,6000,0,&h,&truncated) && h==6000 && !truncated);
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":500}}",390,844,6000,0,&h,&truncated) && h==844 && !truncated);
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":12000}}",390,900,0,0,&h,&truncated) && h==12000 && !truncated);
    assert(measured_page_height("{\"cssContentSize\":{\"height\":100000}}",390,900,0,0,&h,&truncated));
    assert(measured_page_height("{\"cssContentSize\":{\"height\":-1}}",390,844,6000,0,&h,&truncated));
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":18000}}",390,844,6000,8000,&h,&truncated) && h==6000 && truncated);
    assert(!measured_page_height("{\"cssContentSize\":{\"height\":9500}}",390,844,6000,8000,&h,&truncated) && h==1500 && !truncated);
    unsigned int offset=0;
    assert(!anchor_page_offset("{\"result\":{\"cssVisualViewport\":{\"pageY\":8123.5}}}",&offset) && offset==8123);
    assert(anchor_page_offset("{\"result\":{\"cssVisualViewport\":{\"pageY\":-1}}}",&offset));
    assert(node_number("{\"nodeId\":12}")==12 && node_number("{\"nodeId\":0}")==0 && node_number("{\"nodeId\":-1}")==-1);
    puts("PAGE_HEIGHT_PRESETS_PASS");
}
int main(void) {
    page_height_limits();
    page_evidence=DOC_NAV_ACK|DOC_COMMIT|DOC_DOM;
    assert(!fullpage_ready());
    page_evidence|=DOC_LOAD;
    assert(fullpage_ready());
    page_evidence|=DOC_NAV_ERROR;
    assert(!fullpage_ready());
    page_evidence=0;
    puts("FULLPAGE_READINESS_ENUM_PASS");
    page_evidence_case();
    char temp[]="/tmp/mcp-readback-test-XXXXXX";
    assert(mkdtemp(temp) && chdir(temp)==0);
    alarm(65);
    run_case(0,0);run_case(1,95);run_case(2,95);run_case(3,92);
    run_case(4,0);run_case(5,92);run_case(6,0);run_case(7,95);
    alarm(0);
    assert(chdir("/") == 0 && rmdir(temp)==0);
    puts("BEGINFRAME_MISSING_DATA_REGRESSION_PASS");
    return 0;
}
