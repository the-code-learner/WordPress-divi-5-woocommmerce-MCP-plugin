
#define _GNU_SOURCE
#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/types.h>
#include <sys/stat.h>
#include <unistd.h>
/* Only fixed host-generated kernel tokens can enable explicit frame control.
 * Do not change the original launcher flags for other capture paths. */
static int explicit_frame_mode(void) {
  char line[4096];
  FILE *f=fopen("/proc/cmdline","r");
  if(!f) return 0;
  int ok=fgets(line,sizeof(line),f)!=NULL && strchr(line,'\n')!=NULL;
  fclose(f);
  if(!ok) return 0;
  int found=0, selected=0;
  for(char *p=strtok(line," \r\n\t");p;p=strtok(NULL," \r\n\t")) {
    if(strncmp(p,"mcp_capture_path=",17)) continue;
    if(found++) return 0;
    selected=!strcmp(p+17,"beginframe");
  }
  return selected;
}
static const char *B = "/opt/chrome/chrome-headless-shell-linux64/chrome-headless-shell";
int main(int argc, char **argv) {
  if(argc!=2 && !(argc==4 && (!strcmp(argv[1],"capture") || !strcmp(argv[1],"capture-cdp")))) return 65;
  if(!strcmp(argv[1],"verify")){
    unsigned char b[24]={0};
    FILE *f=fopen("/tmp/inert.png","rb");
    if(!f) return 66;
    size_t n=fread(b,1,sizeof(b),f);fclose(f);
    unsigned char head[]={137,80,78,71,13,10,26,10};
    if(n!=24 || memcmp(b,head,8) ||
       b[16]!=0 || b[17]!=0 || b[18]!=1 || b[19]!=134 ||
       b[20]!=0 || b[21]!=0 || b[22]!=1 || b[23]!=104) return 67;
    puts("GUEST_CHROMIUM_VALID_PNG");
    return 0;
  }
  // Trusted bounded PNG base64 transport. Ubuntu busybox-static has no
  // base64 applet: encode the PNG ourselves instead of relying on host tools.
  if(!strcmp(argv[1],"emit") && argc==2) {
    FILE *f=fopen("/tmp/mcp-image.png","rb");
    if(!f) return 74;
    struct stat st;
    if(fstat(fileno(f),&st) || st.st_size<33 || st.st_size>26214400) {
      fclose(f); return 75;
    }
    static const char table[]=
      "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    unsigned char b[3];
    size_t n;
    unsigned col=0;
    while((n=fread(b,1,3,f))>0) {
      unsigned v=((unsigned)b[0]<<16)|((n>1?(unsigned)b[1]:0)<<8)|
        (n>2?(unsigned)b[2]:0);
      char encoded[4]={
        table[(v>>18)&63],table[(v>>12)&63],
        n>1?table[(v>>6)&63]:'=',n>2?table[v&63]:'='
      };
      if(fwrite(encoded,1,4,stdout)!=4) { fclose(f); return 76; }
      col+=4;
      if(col>=76) {
        if(fputc('\n',stdout)==EOF) { fclose(f); return 77; }
        col=0;
      }
    }
    if(ferror(f)) { fclose(f); return 78; }
    fclose(f);
    if(col && fputc('\n',stdout)==EOF) return 79;
    return fflush(stdout)==0 ? 0 : 80;
  }
  if(setgid(1000) || setuid(1000)) return 68;
  setenv("HOME","/home/user",1);
  setenv("XDG_CONFIG_HOME","/home/user",1);
  setenv("LANG","C",1);
  if(!strcmp(argv[1],"capture") || !strcmp(argv[1],"capture-cdp")) {
    char *end=NULL;
    long width=strtol(argv[2],&end,10);
    if(!end || *end || width<240 || width>4096) return 70;
    long height=strtol(argv[3],&end,10);
    if(!end || *end || height<100 || height>8192) return 71;
    char dims[48];
    if(snprintf(dims,sizeof(dims),"--window-size=%ld,%ld",width,height)>=(int)sizeof(dims)) return 72;
    if(!strcmp(argv[1],"capture-cdp")) {
      // DevTools endpoint is guest-loopback ONLY; the page's actual origin
      // remains the isolated 10.0.2.100 local proxy over PHP virtio-serial.
      if(explicit_frame_mode()) {
        execl(B,B,"--headless","--disable-gpu",
            "--enable-begin-frame-control","--run-all-compositor-stages-before-draw",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--remote-debugging-address=127.0.0.1",
            "--remote-debugging-port=9222",
            "--user-data-dir=/tmp/chrome-cdp-profile",
            dims,"about:blank",(char*)NULL);
      } else {
        execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--remote-debugging-address=127.0.0.1",
            "--remote-debugging-port=9222",
            "--user-data-dir=/tmp/chrome-cdp-profile",
            dims,"about:blank",(char*)NULL);
      }
      return 73;
    }
    execl(B,B,"--headless","--disable-gpu",
          "--disable-background-networking","--disable-extensions",
          "--no-first-run","--no-default-browser-check",
          // Some full Divi/WooCommerce pages issue 90+ first-party requests.
          // Virtual time uses PAUSE_IF_NETWORK_FETCHES_PENDING; without a
          // wall-clock capture deadline it can never expire on slow resources.
          // Chrome's own --timeout stops navigation and emits the screenshot
          // even if subresources are still pending. Keep below guest's 110s
          // watchdog and host's 135s QEMU deadline.
          "--virtual-time-budget=5000","--timeout=60000",
          "--user-data-dir=/tmp/chrome-capture-profile",
          dims,"--screenshot=/tmp/mcp-image.png",
          "http://10.0.2.100:8080/",(char*)NULL);
    return 73;
  }
  if(!strcmp(argv[1],"version")) {
    execl(B,B,"--version",(char*)NULL);
  } else if(!strcmp(argv[1],"raster") || !strcmp(argv[1],"js")) {
    const char *fixture="data:text/html,%3C!doctype%20html%3E%3Cmeta%20charset%3D%22utf-8%22%3E%3Cstyle%3Ebody%7Bbackground%3A%23d30000%3Bcolor%3Awhite%7D%3C%2Fstyle%3E%3Cbody%3EMCP%3Cscript%3Edocument.body.dataset.ready%3D'1'%3Bdocument.body.style.backgroundColor%3D'%2300a050'%3B%3C%2Fscript%3E";
    if(!strcmp(argv[1],"js")) {
      execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--user-data-dir=/tmp/chrome-js-profile","--dump-dom",
            fixture,(char*)NULL);
    } else {
      execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--user-data-dir=/tmp/chrome-profile","--window-size=390,360",
            "--screenshot=/tmp/inert.png",fixture,(char*)NULL);
    }
  }
  perror("browser_exec_failed");return 69;
}
