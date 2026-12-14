#!/bin/sh
set -eu
response=$(SCRIPT_FILENAME=/var/www/html/public/index.php SCRIPT_NAME=/index.php \
    REQUEST_METHOD=GET REQUEST_URI=/up SERVER_PROTOCOL=HTTP/1.1 HTTPS=on \
    HTTP_HOST="${APP_URL#https://}" cgi-fcgi -bind -connect 127.0.0.1:9000)
# CGI omits Status on default success. Reject errors even when rendered as HTML.
printf '%s\n' "$response" | awk '
    /^Status:/ && $2 !~ /^200\r?$/ { bad=1 }
    tolower($0) ~ /^content-type:/ { content=1 }
    /^\r?$/ { exit }
    END { exit (bad || !content) }
'
