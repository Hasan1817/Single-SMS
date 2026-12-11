#!/bin/bash
# SMS MONSTER — free SSL for a bare IP address (no domain needed).
#
# Let's Encrypt issues free, publicly trusted certificates for IP
# addresses (short-lived profile, valid ~6 days). This script:
#   1. installs a current Certbot (5.4+, needed for IP certificates),
#   2. gets the free certificate for your server IP (HTTP validation on
#      port 80 — the site must already open on http://YOUR-IP),
#   3. copies it where the panel/web server can use it,
#   4. sets up automatic renewal (twice-daily check + web server reload),
#      so the 6-day certificate never expires.
#
# Run as root from the project folder:
#   bash deploy/setup-free-ssl.sh 164.68.97.241
#   bash deploy/setup-free-ssl.sh 164.68.97.241 /www/wwwroot/164.68.97.241
set -e

IP="${1:-}"
APP_DIR="${2:-$(pwd)}"
if [ "$(id -u)" -ne 0 ]; then
  echo "Please run as root:  sudo bash deploy/setup-free-ssl.sh YOUR-IP"
  exit 1
fi
if [ -z "$IP" ]; then
  echo "Usage: bash deploy/setup-free-ssl.sh YOUR-SERVER-IP [project folder]"
  exit 1
fi
if [ ! -f "$APP_DIR/index.php" ]; then
  echo "index.php not found in: $APP_DIR (pass the project folder as 2nd argument)"
  exit 1
fi
echo "Server IP      : $IP"
echo "Project folder : $APP_DIR"

# 1. Current Certbot in its own venv (distro packages are usually too old
#    for IP certificates; 5.4+ is required for webroot IP issuance).
if [ ! -x /opt/certbot/bin/certbot ]; then
  echo "Installing Certbot..."
  dnf install -y python3 python3-pip >/dev/null 2>&1 || true
  python3 -m venv /opt/certbot
  /opt/certbot/bin/pip install --quiet --upgrade pip certbot
fi
CERTBOT=/opt/certbot/bin/certbot
echo "Certbot        : $("$CERTBOT" --version 2>&1)"

# Port 80 must be open for Let's Encrypt HTTP validation.
if systemctl is-active --quiet firewalld; then
  firewall-cmd --permanent --add-service=http >/dev/null
  firewall-cmd --permanent --add-service=https >/dev/null
  firewall-cmd --reload >/dev/null
  echo "Firewall       : ports 80 + 443 opened (firewalld)"
fi

# 2. Get the free IP certificate (webroot = project folder; the
#    .well-known challenge file is served directly by Apache/Nginx rules).
mkdir -p "$APP_DIR/.well-known/acme-challenge"
chown -R www:www "$APP_DIR/.well-known" 2>/dev/null || true
"$CERTBOT" certonly \
  --preferred-profile shortlived \
  --webroot --webroot-path "$APP_DIR" \
  --ip-address "$IP" \
  --non-interactive --agree-tos --register-unsafely-without-email \
  --keep-until-expiring

# 3. Deploy hook: copy the fresh certificate where the panel/web server
#    reads it, then reload the web server. Also used on every renewal.
cat > /usr/local/bin/sms-monster-ssl-deploy.sh <<HOOK
#!/bin/bash
# Copies the renewed IP certificate into place and reloads the web server.
SRC="/etc/letsencrypt/live/$IP"
mkdir -p /etc/sms-monster-ssl
cp -f "\$SRC/fullchain.pem" /etc/sms-monster-ssl/fullchain.pem
cp -f "\$SRC/privkey.pem" /etc/sms-monster-ssl/privkey.pem
chmod 600 /etc/sms-monster-ssl/privkey.pem
# aaPanel-style certificate folders for this IP site, if present.
for dir in /www/server/panel/vhost/cert/$IP /www/server/panel/vhost/cert/${IP}_*; do
  if [ -d "\$dir" ]; then
    cp -f "\$SRC/fullchain.pem" "\$dir/fullchain.pem"
    cp -f "\$SRC/privkey.pem" "\$dir/privkey.pem"
  fi
done
if command -v nginx >/dev/null 2>&1 && nginx -t >/dev/null 2>&1; then
  nginx -s reload 2>/dev/null || true
fi
if command -v apachectl >/dev/null 2>&1; then
  apachectl graceful 2>/dev/null || true
fi
HOOK
chmod +x /usr/local/bin/sms-monster-ssl-deploy.sh
/usr/local/bin/sms-monster-ssl-deploy.sh

# 4. Automatic renewal: IP certificates live ~6 days, so check twice a
#    day; Certbot only renews when expiry is near, then runs the hook.
cat > /etc/cron.d/sms-monster-ssl <<CRON
# SMS MONSTER free IP SSL auto-renewal (Let's Encrypt short-lived cert)
17 3,15 * * * root $CERTBOT renew --quiet --deploy-hook /usr/local/bin/sms-monster-ssl-deploy.sh
CRON
chmod 644 /etc/cron.d/sms-monster-ssl

echo ""
echo "Free SSL certificate ready for https://$IP"
echo "Certificate files:"
echo "  /etc/sms-monster-ssl/fullchain.pem"
echo "  /etc/sms-monster-ssl/privkey.pem"
echo ""
echo "Last step in the panel: open the site's SSL settings and either"
echo "  - if the panel already picked the certificate up, just enable"
echo "    Force HTTPS, or"
echo "  - choose 'Other certificate' and paste the two files above"
echo "    (fullchain.pem = certificate, privkey.pem = private key)."
echo "Renewal is automatic (checked twice daily); the certificate is"
echo "valid about 6 days at a time and renews by itself before expiry."
