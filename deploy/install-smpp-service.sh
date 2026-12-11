#!/bin/bash
# SMS MONSTER — SMPP server service installer for AlmaLinux VPS.
#
# Installs the SMPP server as a systemd service so it starts on boot and
# restarts by itself if it ever stops, opens the SMPP port in firewalld,
# and labels the port for SELinux. Run as root from the project folder:
#
#   bash deploy/install-smpp-service.sh
#   bash deploy/install-smpp-service.sh /www/wwwroot/your-domain.com 2775
#
# Arguments: [project folder] [port]. PHP binary can be forced with
# PHP_BIN=/path/to/php bash deploy/install-smpp-service.sh
set -e

APP_DIR="${1:-$(pwd)}"
PORT="${2:-2775}"

if [ "$(id -u)" -ne 0 ]; then
  echo "Please run as root:  sudo bash deploy/install-smpp-service.sh"
  exit 1
fi
if [ ! -f "$APP_DIR/smpp/smpp_server.php" ]; then
  echo "smpp/smpp_server.php not found in: $APP_DIR"
  echo "Run this from the project folder, or pass the folder as the first argument."
  exit 1
fi

# Find PHP (panel installs keep their own PHP builds).
if [ -z "$PHP_BIN" ]; then
  for candidate in /www/server/php/83/bin/php /www/server/php/82/bin/php \
                   /www/server/php/81/bin/php /www/server/php/80/bin/php; do
    if [ -x "$candidate" ]; then PHP_BIN="$candidate"; break; fi
  done
fi
if [ -z "$PHP_BIN" ]; then PHP_BIN="$(command -v php || true)"; fi
if [ -z "$PHP_BIN" ] || [ ! -x "$PHP_BIN" ]; then
  echo "PHP not found. Install PHP 8.2+ in your panel first, or run:"
  echo "  PHP_BIN=/path/to/php bash deploy/install-smpp-service.sh"
  exit 1
fi
echo "Project folder : $APP_DIR"
echo "PHP            : $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"
echo "SMPP port      : $PORT"
for ext in pdo_sqlite mbstring; do
  if ! "$PHP_BIN" -m | grep -qi "^$ext$"; then
    echo "WARNING: PHP extension '$ext' is missing — enable it in your panel PHP settings."
  fi
done

# Web user (panel PHP runs as www on most AlmaLinux panels).
WEB_USER="root"
for candidate in www apache nginx; do
  if id "$candidate" >/dev/null 2>&1; then WEB_USER="$candidate"; break; fi
done
echo "Service user   : $WEB_USER"
mkdir -p "$APP_DIR/storage/logs"
chown -R "$WEB_USER":"$WEB_USER" "$APP_DIR/storage" 2>/dev/null || true
chmod 775 "$APP_DIR/storage" "$APP_DIR/storage/logs" 2>/dev/null || true

cat > /etc/systemd/system/sms-monster-smpp.service <<EOF
[Unit]
Description=SMS MONSTER SMPP Server
After=network.target

[Service]
Type=simple
WorkingDirectory=$APP_DIR
ExecStart=$PHP_BIN $APP_DIR/smpp/smpp_server.php --port=$PORT
Restart=always
RestartSec=3
User=$WEB_USER

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable sms-monster-smpp >/dev/null
systemctl restart sms-monster-smpp
sleep 2

# Open the port in firewalld (AlmaLinux default firewall).
if systemctl is-active --quiet firewalld; then
  firewall-cmd --permanent --add-port="$PORT"/tcp >/dev/null
  firewall-cmd --reload >/dev/null
  echo "Firewall       : port $PORT/tcp opened (firewalld)"
else
  echo "Firewall       : firewalld not running — open port $PORT/tcp in your panel/cloud firewall if needed"
fi

# SELinux (AlmaLinux enforcing by default): allow binding this port.
if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce)" = "Enforcing" ]; then
  if command -v semanage >/dev/null 2>&1; then
    semanage port -a -t http_port_t -p tcp "$PORT" 2>/dev/null \
      || semanage port -m -t http_port_t -p tcp "$PORT" 2>/dev/null || true
    systemctl restart sms-monster-smpp
    sleep 2
    echo "SELinux        : port $PORT/tcp labelled for the service"
  else
    echo "SELinux        : enforcing, semanage missing — if the service fails, run:"
    echo "                 dnf install -y policycoreutils-python-utils"
    echo "                 semanage port -a -t http_port_t -p tcp $PORT"
  fi
fi

echo ""
systemctl --no-pager --full status sms-monster-smpp | head -12 || true
echo ""
if ss -tlnp 2>/dev/null | grep -q ":$PORT "; then
  echo "SMPP server is LISTENING on port $PORT. Companies can now connect."
  echo "Check in the panel: Admin -> SMPP Connections should show 'Running on port $PORT'."
else
  echo "SMPP server is NOT listening yet. See the log:"
  echo "  journalctl -u sms-monster-smpp -n 50 --no-pager"
  echo "  tail -n 50 $APP_DIR/storage/logs/smpp.log"
fi
echo ""
echo "Useful commands:"
echo "  systemctl status sms-monster-smpp     # is it running?"
echo "  systemctl restart sms-monster-smpp    # restart after code update"
echo "  journalctl -u sms-monster-smpp -f     # live log"
