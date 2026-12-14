#!/bin/bash
# GymDeskHub Local Mac Mini Listener for TeamOffice Z305 (TCP/IP Push Port 6016)
# Zero dependencies: uses macOS built-in bash, perl, curl, and launchd.

set -u

CONFIG_DIR="$HOME/.gymdeskhub"
CONFIG_FILE="$CONFIG_DIR/z305-listener.conf"
PLIST_FILE="$HOME/Library/LaunchAgents/com.gymdeskhub.z305-listener.plist"
LOG_FILE="$CONFIG_DIR/z305-listener.log"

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
    <string>com.gymdeskhub.z305-listener</string>
    <key>ProgramArguments</key>
    <array>
        <string>/bin/bash</string>
        <string>${SCRIPT_PATH}</string>
    </array>
    <key>RunAtLoad</key>
    <true/>
    <key>KeepAlive</key>
    <true/>
    <key>StandardOutPath</key>
    <string>${LOG_FILE}</string>
    <key>StandardErrorPath</key>
    <string>${LOG_FILE}</string>
</dict>
</plist>
EOF

    pkill -f "LocalPort=>6016" 2>/dev/null || true
    launchctl unload "$PLIST_FILE" 2>/dev/null || true
    launchctl load -w "$PLIST_FILE"

    echo "Installed and started GymDeskHub Z305 Mac Listener on TCP port 6016."
    echo "Log file: $LOG_FILE"
    sleep 1
    tail -n 10 "$LOG_FILE" 2>/dev/null || true
    exit 0
fi

if [ ! -f "$CONFIG_FILE" ]; then
    echo "Missing config: $CONFIG_FILE. Run with --install first."
    exit 1
fi

# shellcheck disable=SC1090
source "$CONFIG_FILE"

export GDH_API_BASE="${API_BASE%/}"
export GDH_BRIDGE_SECRET="$BRIDGE_SECRET"

exec /usr/bin/perl -MIO::Socket::INET -e '
$|=1;
my $api = $ENV{GDH_API_BASE};
my $sec = $ENV{GDH_BRIDGE_SECRET};
my $srv = IO::Socket::INET->new(
    LocalPort => 6016,
    Proto     => "tcp",
    Listen    => 16,
    ReuseAddr => 1
) or die "Cannot bind port 6016: $!\n";

print scalar(localtime()), " [Z305] Listening on TCP port 6016 -> $api/staff-punches\n";

my $last_tid = "";
my $tid_tries = 0;
my $locked_ack_idx = -1;
my @ack_builders = (
    sub { my ($t,$tt,$du,$ti,$sn,$ev) = @_; return "<?xml version=\"1.0\"?><Message><TerminalType>$tt</TerminalType><DeviceUID>$du</DeviceUID><TerminalID>$ti</TerminalID><DeviceSerialNo>$sn</DeviceSerialNo><TransID>$t</TransID><Event>$ev</Event><Response>OK</Response></Message>\0"; },
    sub { my ($t,$tt,$du,$ti,$sn,$ev) = @_; return "<?xml version=\"1.0\"?><Message><TerminalType>$tt</TerminalType><DeviceUID>$du</DeviceUID><TerminalID>$ti</TerminalID><DeviceSerialNo>$sn</DeviceSerialNo><TransID>$t</TransID><Response>OK</Response></Message>\0"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Status>OK</Status><TransID>$t</TransID></Message>\0"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Status>OK</Status></Message>\0"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Response>SUCCESS</Response><TransID>$t</TransID></Message>\0"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Result>1</Result><TransID>$t</TransID></Message>\0"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Response>OK</Response></Message>"; },
    sub { my ($t) = @_; return "OK\r\n"; },
    sub { my ($t) = @_; return "OK"; },
    sub { my ($t) = @_; return "<?xml version=\"1.0\"?><Message><Act>OK</Act><TransID>$t</TransID></Message>\0"; },
);

while (my $cli = $srv->accept()) {
    my $buf = "";
    my $chunk = "";
    while (sysread($cli, $chunk, 4096)) {
        $buf .= $chunk;
        last if $buf =~ /<\/Message>/i || index($buf, "\0") >= 0 || length($buf) > 32768;
    }

    while ($buf =~ s/^(.*?<\/Message>)\s*\0?//si) {
        my $msg = $1;
        $msg =~ s/\0+//g;
        my ($tid) = $msg =~ /<TransID>(.*?)<\/TransID>/i;
        my ($tt)  = $msg =~ /<TerminalType>(.*?)<\/TerminalType>/i;
        my ($du)  = $msg =~ /<DeviceUID>(.*?)<\/DeviceUID>/i;
        my ($ti)  = $msg =~ /<TerminalID>(.*?)<\/TerminalID>/i;
        my ($sn)  = $msg =~ /<DeviceSerialNo>(.*?)<\/DeviceSerialNo>/i;
        my ($evt) = $msg =~ /<Event>(.*?)<\/Event>/i;
        my ($uid) = $msg =~ /<UserID>(.*?)<\/UserID>/i;
        my ($yr)  = $msg =~ /<Year>(\d+)<\/Year>/i;
        my ($mo)  = $msg =~ /<Month>(\d+)<\/Month>/i;
        my ($dy)  = $msg =~ /<Day>(\d+)<\/Day>/i;
        my ($hr)  = $msg =~ /<Hour>(\d+)<\/Hour>/i;
        my ($mi)  = $msg =~ /<Minute>(\d+)<\/Minute>/i;
        my ($sc)  = $msg =~ /<Second>(\d+)<\/Second>/i;

        my $ack_tid = defined $tid ? $tid : "0";
        if ($ack_tid eq $last_tid && $locked_ack_idx < 0) {
            $tid_tries++;
        } else {
            if ($last_tid ne "" && $ack_tid ne $last_tid && $locked_ack_idx < 0) {
                $locked_ack_idx = $tid_tries % scalar(@ack_builders);
                print scalar(localtime()), " [Z305] Locked working ACK format #$locked_ack_idx\n";
            }
            $last_tid = $ack_tid;
            $tid_tries = 0 if $locked_ack_idx < 0;
        }

        my $ack_idx = $locked_ack_idx >= 0 ? $locked_ack_idx : ($tid_tries % scalar(@ack_builders));
        my $ack = $ack_builders[$ack_idx]->($ack_tid, $tt||"S560", $du||"", $ti||"1", $sn||"", $evt||"TimeLog");
        eval { syswrite($cli, $ack); };
        select(undef, undef, undef, 0.3);

        if (defined $evt && $evt =~ /^TimeLog$/i && defined $uid && $uid ne "" && defined $yr && $yr >= 2020 && defined $mo && defined $dy && defined $hr && defined $mi && defined $sc) {
            if ($tid_tries > 0 && $locked_ack_idx < 0) {
                print scalar(localtime()), " [Z305] Retry TransID=$ack_tid with ACK#$ack_idx\n";
            } else {
                $uid =~ s/^\s+|\s+$//g;
                my $ts = sprintf("%04d-%02d-%02d %02d:%02d:%02d", $yr, $mo, $dy, $hr, $mi, $sc);
                my $safe_uid = $uid;
                $safe_uid =~ s/\\/\\\\/g;
                $safe_uid =~ s/"/\\"/g;
                my $json = "{\"punches\":[{\"machine_user_id\":\"$safe_uid\",\"punch_time\":\"$ts\"}]}";

                my $pid = open(my $fh, "-|", "/usr/bin/curl", "-sS", "--max-time", "10",
                    "-X", "POST", "$api/staff-punches",
                    "-H", "X-Bridge-Secret: $sec",
                    "-H", "Content-Type: application/json",
                    "-d", $json);
                my $resp = $pid ? do { local $/; <$fh> } : "curl_spawn_failed";
                close($fh) if $pid;
                $resp =~ s/\s+/ /g;
                print scalar(localtime()), " [Z305] Event=" . ($evt || "?") . " TransID=" . ($tid || "?") . " UserID=$uid Time=$ts => $resp\n";
            }
        } else {
            print scalar(localtime()), " [Z305] Packet Event=" . ($evt || "?") . " TransID=" . ($tid || "?") . "\n";
        }
    }
    eval { shutdown($cli, 1); };
    close($cli);
}
'
