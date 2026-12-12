#!/bin/bash
# GymDeskHub Local Mac Mini Bridge for Hikvision Access Control (Block / Unblock)
# Zero dependencies: uses macOS built-in bash, curl, osascript (JXA), and launchd.

set -u

CONFIG_DIR="$HOME/.gymdeskhub"
CONFIG_FILE="$CONFIG_DIR/hikvision-bridge.conf"
PLIST_FILE="$HOME/Library/LaunchAgents/com.gymdeskhub.hikvision-sync.plist"
LOG_FILE="$CONFIG_DIR/hikvision-sync.log"

if [ "${1:-}" = "--install" ]; then
    API_BASE="${2:-}"
    BRIDGE_SECRET="${3:-}"
    if [ -z "$API_BASE" ] || [ -z "$BRIDGE_SECRET" ]; then
        echo "Usage: $0 --install <API_BASE_URL> <BRIDGE_SECRET>"
        exit 1
    fi

    mkdir -p "$CONFIG_DIR" "$HOME/Library/LaunchAgents"
    cat > "$CONFIG_FILE" <<EOF
API_BASE="$API_BASE"
BRIDGE_SECRET="$BRIDGE_SECRET"
EOF
    chmod 600 "$CONFIG_FILE"

    SCRIPT_PATH="$(cd "$(dirname "$0")" && pwd)/$(basename "$0")"
    cat > "$PLIST_FILE" <<EOF
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key>
    <string>com.gymdeskhub.hikvision-sync</string>
    <key>ProgramArguments</key>
    <array>
        <string>/bin/bash</string>
        <string>${SCRIPT_PATH}</string>
    </array>
    <key>StartInterval</key>
    <integer>30</integer>
    <key>RunAtLoad</key>
    <true/>
    <key>StandardOutPath</key>
    <string>${LOG_FILE}</string>
    <key>StandardErrorPath</key>
    <string>${LOG_FILE}</string>
</dict>
</plist>
EOF

    launchctl unload "$PLIST_FILE" >/dev/null 2>&1 || true
    launchctl load "$PLIST_FILE"
    echo "Installed and started GymDeskHub Hikvision Mac Bridge (runs every 30s)."
    echo "Running initial sync check..."
    exec /bin/bash "$SCRIPT_PATH"
fi

if [ ! -f "$CONFIG_FILE" ]; then
    echo "Missing $CONFIG_FILE. Run with --install first."
    exit 1
fi

# shellcheck disable=SC1090
source "$CONFIG_FILE"

RESP=$(/usr/bin/curl -fsS --max-time 15 -H "Accept: application/json" -H "X-Bridge-Secret: $BRIDGE_SECRET" "$API_BASE/commands" 2>/dev/null) || exit 0

PARSED=$(/usr/bin/osascript -l JavaScript -e '
function run(argv) {
    var data = JSON.parse(argv[0]);
    if (!data || !data.commands || !data.commands.length) return "";
    return data.commands.map(function(c) {
        return [
            c.id,
            c.ip_address,
            c.port || 80,
            c.username || "admin",
            c.password || "",
            c.employee_no,
            c.action
        ].join("\t");
    }).join("\n");
}
' "$RESP" 2>/dev/null) || exit 0

[ -z "$PARSED" ] && exit 0

while IFS=$'\t' read -r CMD_ID IP PORT USER PASS EMP_NO ACTION; do
    [ -z "$CMD_ID" ] && continue

    if [ "$ACTION" = "block" ]; then
        BEGIN_TIME="2000-01-01T00:00:00"
        END_TIME="2000-01-02T00:00:00"
    else
        BEGIN_TIME="2020-01-01T00:00:00"
        END_TIME="2037-12-31T23:59:59"
    fi

    BODY=$(/usr/bin/osascript -l JavaScript -e '
    function run(argv) {
        return JSON.stringify({
            UserInfo: {
                employeeNo: argv[0],
                Valid: { enable: true, beginTime: argv[1], endTime: argv[2] }
            }
        });
    }
    ' "$EMP_NO" "$BEGIN_TIME" "$END_TIME")

    DEV_OUT=$(/usr/bin/curl -sS --max-time 6 --digest -u "${USER}:${PASS}" \
        -X PUT -H "Content-Type: application/json" -d "$BODY" \
        "http://${IP}:${PORT}/ISAPI/AccessControl/UserInfo/Modify?format=json" 2>&1)
    CURL_RC=$?

    OK=$(/usr/bin/osascript -l JavaScript -e '
    function run(argv) {
        try {
            var r = JSON.parse(argv[0]);
            return (r.statusCode === 1 || r.statusString === "OK") ? "1" : "0";
        } catch (e) { return "0"; }
    }
    ' "$DEV_OUT" 2>/dev/null)

    if [ "$CURL_RC" -eq 0 ] && [ "$OK" = "1" ]; then
        ACK_BODY='{"status":"completed"}'
        echo "$(date '+%Y-%m-%d %H:%M:%S') OK cmd=$CMD_ID emp=$EMP_NO action=$ACTION ip=$IP"
    else
        ACK_BODY=$(/usr/bin/osascript -l JavaScript -e '
        function run(argv) {
            return JSON.stringify({ status: "failed", error: (argv[0] || "Device error").slice(0, 500) });
        }
        ' "$DEV_OUT")
        echo "$(date '+%Y-%m-%d %H:%M:%S') FAIL cmd=$CMD_ID emp=$EMP_NO action=$ACTION ip=$IP err=$DEV_OUT"
    fi

    /usr/bin/curl -fsS --max-time 10 -X POST \
        -H "Accept: application/json" \
        -H "Content-Type: application/json" \
        -H "X-Bridge-Secret: $BRIDGE_SECRET" \
        -d "$ACK_BODY" \
        "$API_BASE/commands/$CMD_ID/ack" >/dev/null 2>&1 || true
done <<< "$PARSED"
