# Research-only WPE WebKit 2.54+ with built-in WPEPlatform headless.
FROM debian:unstable-slim
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update -qq \
 && apt-get install -y --no-install-recommends python3 ca-certificates libwpewebkit-2.0-1 wpewebkit-webdriver \
 && rm -rf /var/lib/apt/lists/* \
 && test -x /usr/lib/x86_64-linux-gnu/wpe-webkit-2.0/MiniBrowser \
 && command -v WPEWebDriver \
 && ln -s /usr/lib/x86_64-linux-gnu/wpe-webkit-2.0/MiniBrowser /usr/local/bin/MiniBrowser \
 && useradd --uid 10001 --create-home --shell /bin/sh wpeprobe
USER 10001:10001
ENV HOME=/home/wpeprobe WPE_PLATFORM=headless
WORKDIR /home/wpeprobe
