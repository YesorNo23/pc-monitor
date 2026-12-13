#!/bin/sh
# sudo sh install.sh [uninstall]
set -e
[ "$(id -u)" = 0 ] || { echo "run with sudo"; exit 1; }
SRC=$(cd "$(dirname "$0")" && pwd)
OS=$(uname -s | tr A-Z a-z)
case $(uname -m) in x86_64) ARCH=amd64 ;; arm64|aarch64) ARCH=arm64 ;; *) echo "unsupported CPU"; exit 1 ;; esac
UNIT=/etc/systemd/system/pc-agent.service
PLIST=/Library/LaunchDaemons/local.pcagent.plist
if [ $OS = darwin ]; then DIR=/usr/local/pc-agent; launchctl unload $PLIST 2>/dev/null || true
else DIR=/opt/pc-agent; systemctl disable --now pc-agent 2>/dev/null || true; fi
if [ "$1" = uninstall ]; then rm -rf $DIR $UNIT $PLIST; echo removed; exit 0; fi
mkdir -p $DIR
cp "$SRC/bin/pc-agent-$OS-$ARCH" $DIR/pc-agent
cp "$SRC/config.json" $DIR/
chmod 755 $DIR/pc-agent; chmod 600 $DIR/config.json
if [ $OS = darwin ]; then
  xattr -d com.apple.quarantine $DIR/pc-agent 2>/dev/null || true
  cat > $PLIST <<P
<?xml version="1.0" encoding="UTF-8"?>
<plist version="1.0"><dict>
<key>Label</key><string>local.pcagent</string>
<key>ProgramArguments</key><array><string>$DIR/pc-agent</string></array>
<key>RunAtLoad</key><true/><key>KeepAlive</key><true/>
</dict></plist>
P
  launchctl load -w $PLIST
else
  cat > $UNIT <<U
[Unit]
Description=PC Agent
After=network-online.target
[Service]
ExecStart=$DIR/pc-agent
Restart=always
[Install]
WantedBy=multi-user.target
U
  systemctl daemon-reload; systemctl enable --now pc-agent
fi
echo "installed to $DIR"
