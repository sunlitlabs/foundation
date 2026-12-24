#!/usr/bin/env bash
# Runs server_proxy.conf in a throwaway stock nginx shaped like an NPM proxy host.
# Usage: ./test.sh   (NGINX_BIN=/path/to/nginx if it is not on PATH; needs curl and python3)
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
nginx=${NGINX_BIN:-nginx}
tmp=$(mktemp -d)
port=18480 app=18481 dead=18482
trap 'kill $(cat "$tmp/nginx.pid" 2>/dev/null) ${app_pid:-} 2>/dev/null || true; rm -rf "$tmp"' EXIT

cat > "$tmp/app.py" <<'PY'
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import sys, time
class H(BaseHTTPRequestHandler):
    def do_GET(self):
        if self.path == '/slow': time.sleep(3)
        code = int(self.path.strip('/')) if self.path.strip('/').isdigit() else 200
        self.send_response(code); self.end_headers(); self.wfile.write(b'from-app')
    def log_message(self, *a): pass
ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
PY
python3 -I "$tmp/app.py" $app & app_pid=$!

sed "s#/data/nginx/custom#$here#" "$here/server_proxy.conf" > "$tmp/custom.conf"
# Like NPM: the backend is in variables, and the custom file is included at server level.
server() { echo "server { listen 127.0.0.1:$1; location / { set \$server 127.0.0.1; set \$port $2; proxy_read_timeout 1s; proxy_pass http://\$server:\$port\$request_uri; } include $tmp/custom.conf; }"; }
cat > "$tmp/nginx.conf" <<CONF
pid $tmp/nginx.pid;
error_log $tmp/error.log;
events {}
http {
  access_log off;
  types { text/html html; }
  client_body_temp_path $tmp/body; proxy_temp_path $tmp/proxy; fastcgi_temp_path $tmp/fcgi; uwsgi_temp_path $tmp/uwsgi; scgi_temp_path $tmp/scgi;
  $(server $port $dead)
  $(server $((port + 3)) $app)
}
CONF
"$nginx" -p "$tmp" -c "$tmp/nginx.conf" -e "$tmp/error.log"
for _ in $(seq 50); do curl -so /dev/null "http://127.0.0.1:$app/" && break; sleep 0.1; done

fail=0
check() { # name, expected status, text the response must contain, curl args
    local name=$1 status=$2 text=$3; shift 3
    local out; out=$(curl -si "$@" || true)
    if [[ $(head -1 <<<"$out") == *" $status "* ]] && grep -qi -- "$text" <<<"$out"; then echo "ok   $name"; else echo "FAIL $name"; head -8 <<<"$out"; fail=1; fi
}
down=http://127.0.0.1:$port up=http://127.0.0.1:$((port + 3))
check "backend down: 503 with the page"      503 "Back shortly"            "$down/"
check "backend down: Retry-After"            503 "Retry-After: 10"         "$down/"
check "backend down: not cached"             503 "Cache-Control: no-store" "$down/"
check "backend down: POST is 503, not 405"   503 "Back shortly"            -X POST -d a=1 "$down/api"
check "backend too slow: 503 with the page"  503 "Back shortly"            "$up/slow"
check "page is not reachable directly"       404 "Not Found"               "$down/__updating.html"
for code in 502 503 504; do check "app's own $code passes through" $code from-app "$up/$code"; done
check "healthy app is untouched"             200 from-app                  "$up/"
exit $fail
