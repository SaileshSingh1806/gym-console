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

exec /usr/bin/perl -MIO::Socket::INET -MIO::Select -MJSON::PP -MTime::Local -e '
$|=1;
$SIG{PIPE}="IGNORE";
my $api = $ENV{GDH_API_BASE};
my $sec = $ENV{GDH_BRIDGE_SECRET};
my $srv = IO::Socket::INET->new(LocalPort=>6016, Proto=>"tcp", Listen=>16, ReuseAddr=>1)
    or die "Cannot bind port 6016: $!\n";
print scalar(localtime()), " [Z305] Listening on TCP port 6016\n";

sub field {
    my ($msg,$tag)=@_;
    my ($v)=$msg =~ m{<$tag>([^<>]*)</$tag>}i;
    return defined($v) ? $v : "";
}

sub persist {
    my ($msg)=@_;
    my $tid=field($msg,"TransID");
    my $uid=field($msg,"UserID");
    return 0 unless $tid =~ /^\d{1,20}$/ && $uid =~ /^[A-Za-z0-9_-]{1,64}$/;
    return 0 unless field($msg,"Event") eq "TimeLog";
    my @parts=map { field($msg,$_) } qw(Year Month Day Hour Minute Second);
    return 0 if grep { !/^\d{1,4}$/ } @parts;
    my ($y,$m,$d,$h,$min,$s)=@parts;
    return 0 unless $y>=2020 && $y<=2099 && $m>=1 && $m<=12 && $d>=1 && $d<=31 && $h<=23 && $min<=59 && $s<=59;
    my $valid=eval { Time::Local::timegm($s,$min,$h,$d,$m-1,$y); 1 };
    return 0 unless $valid;
    my $ts=sprintf("%04d-%02d-%02d %02d:%02d:%02d",@parts);
    my $json=encode_json({punches=>[{
        machine_user_id=>$uid, punch_time=>$ts,
        transaction_id=>$tid, device_serial=>field($msg,"DeviceSerialNo"),
        device_uid=>field($msg,"DeviceUID"), attend_stat=>field($msg,"AttendStat"),
        verification_mode=>field($msg,"VerifMode")
    }]});
    my $pid=open(my $fh,"-|","/usr/bin/curl","-fsS","--max-time","5",
        "-X","POST","$api/staff-punches","-H","X-Bridge-Secret: $sec",
        "-H","Content-Type: application/json","-d",$json);
    return 0 unless $pid;
    my $resp=do { local $/; <$fh> };
    my $ok=close($fh);
    my $result=eval { decode_json($resp // "") };
    unless ($ok && ref($result) eq "HASH" && $result->{success}
        && (($result->{inserted}//0)+($result->{duplicates}//0)==1)) {
        print scalar(localtime()), " [Z305] TransID=$tid storage not confirmed; no ACK\n";
        return 0;
    }
    print scalar(localtime()), " [Z305] TransID=$tid stored or duplicate\n";
    return 1;
}

sub write_all {
    my ($socket,$bytes)=@_;
    while (length($bytes)) {
        my $n=syswrite($socket,$bytes);
        return 0 unless defined($n) && $n>0;
        substr($bytes,0,$n,"");
    }
    return 1;
}

while (my $cli=$srv->accept()) {
    my $select=IO::Select->new($cli);
    my $buf="";
    CONNECTION: while ($select->can_read(10)) {
        my $chunk="";
        my $n=sysread($cli,$chunk,8192);
        last unless defined($n) && $n>0;
        $buf.=$chunk;
        while ($buf =~ s/^([^\x00]*)\x00//s) {
            my $msg=$1;
            next unless length($msg);
            last CONNECTION if length($msg)>32768;
            my $tid=field($msg,"TransID");
            last CONNECTION unless persist($msg);
            my $ack="<?xml version=\"1.0\"?><Message><TransID>$tid</TransID><Return>1</Return></Message>\x00";
            last CONNECTION unless write_all($cli,$ack);
            print scalar(localtime()), " [Z305] ACK TransID=$tid hex=",unpack("H*",$ack),"\n";
        }
        last if length($buf)>32768;
    }
    close($cli);
}
'
