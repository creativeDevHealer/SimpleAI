#!/bin/bash

# PDF Generation Dependencies Installer for Ubuntu/Debian
# הרצה: sudo bash install_pdf_dependencies.sh

echo "================================"
echo "PDF Dependencies Installer"
echo "================================"
echo ""

# בדיקת root privileges
if [ "$EUID" -ne 0 ]; then 
    echo "❌ Please run as root (use sudo)"
    exit 1
fi

echo "📦 Updating package lists..."
apt-get update -qq

echo ""
echo "📦 Installing Node.js and NPM..."
# התקן Node.js 18.x LTS
if ! command -v node &> /dev/null; then
    curl -fsSL https://deb.nodesource.com/setup_18.x | bash -
    apt-get install -y nodejs
    echo "✓ Node.js installed: $(node --version)"
else
    echo "✓ Node.js already installed: $(node --version)"
fi

echo ""
echo "📦 Installing Chromium..."
if ! command -v chromium-browser &> /dev/null && ! command -v chromium &> /dev/null; then
    # נסה להתקין chromium-browser רגיל
    apt-get install -y chromium-browser
    
    # אם לא עבד, נסה chromium
    if ! command -v chromium-browser &> /dev/null; then
        apt-get install -y chromium
    fi
    
    # אם גם זה לא עבד, נסה Google Chrome
    if ! command -v chromium-browser &> /dev/null && ! command -v chromium &> /dev/null; then
        echo "   Chromium not available in repository, trying Google Chrome..."
        wget -q https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb
        apt-get install -y ./google-chrome-stable_current_amd64.deb
        rm google-chrome-stable_current_amd64.deb
    fi
else
    echo "✓ Chromium/Chrome already installed"
fi

# בדוק איזה chrome התקין
if command -v chromium-browser &> /dev/null; then
    CHROME_PATH=$(which chromium-browser)
    CHROME_VERSION=$(chromium-browser --version 2>/dev/null || echo "Unknown")
elif command -v chromium &> /dev/null; then
    CHROME_PATH=$(which chromium)
    CHROME_VERSION=$(chromium --version 2>/dev/null || echo "Unknown")
elif command -v google-chrome &> /dev/null; then
    CHROME_PATH=$(which google-chrome)
    CHROME_VERSION=$(google-chrome --version 2>/dev/null || echo "Unknown")
else
    echo "❌ Chrome/Chromium installation failed!"
    exit 1
fi

echo "✓ Chrome/Chromium installed: $CHROME_PATH"
echo "  Version: $CHROME_VERSION"

echo ""
echo "📦 Installing Chrome dependencies..."
apt-get install -y \
    xdg-utils \
    fonts-liberation \
    fonts-noto-color-emoji \
    fonts-roboto \
    libasound2 \
    libatk-bridge2.0-0 \
    libatk1.0-0 \
    libatspi2.0-0 \
    libcairo2 \
    libcups2 \
    libdbus-1-3 \
    libdrm2 \
    libgbm1 \
    libglib2.0-0 \
    libgtk-3-0 \
    libnspr4 \
    libnss3 \
    libpango-1.0-0 \
    libx11-6 \
    libxcb1 \
    libxcomposite1 \
    libxdamage1 \
    libxext6 \
    libxfixes3 \
    libxkbcommon0 \
    libxrandr2 \
    libxshmfence1 \
    libgconf-2-4 \
    libxss1 \
    > /dev/null 2>&1

echo "✓ Chrome dependencies installed"

echo ""
echo "📦 Installing PHP extensions (if needed)..."
apt-get install -y \
    php-gd \
    php-curl \
    php-mbstring \
    php-xml \
    > /dev/null 2>&1

echo "✓ PHP extensions installed"

echo ""
echo "🔧 Configuring permissions..."

# הוסף את משתמש PHP-FPM לקבוצות הנדרשות
PHP_USER="www-data"

# בדוק איזה משתמש מריץ PHP-FPM
if ps aux | grep -q "php.*fpm"; then
    PHP_FPM_USER=$(ps aux | grep "php.*fpm" | grep -v grep | grep "pool" | head -1 | awk '{print $1}')
    if [ ! -z "$PHP_FPM_USER" ]; then
        PHP_USER=$PHP_FPM_USER
    fi
fi

echo "   PHP-FPM user: $PHP_USER"

# הוסף לקבוצות
usermod -a -G video $PHP_USER 2>/dev/null
usermod -a -G audio $PHP_USER 2>/dev/null
usermod -a -G render $PHP_USER 2>/dev/null

echo "✓ User permissions configured"

echo ""
echo "🔧 Creating required directories..."

# מצא את נתיב הפרויקט
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
PROJECT_DIR=$SCRIPT_DIR

# צור תיקיות נדרשות
mkdir -p "$PROJECT_DIR/public/uploads/temp"
mkdir -p "$PROJECT_DIR/public/uploads/pdfs"
mkdir -p "$PROJECT_DIR/writable/logs"

# הגדר הרשאות
chown -R $PHP_USER:$PHP_USER "$PROJECT_DIR/public/uploads"
chown -R $PHP_USER:$PHP_USER "$PROJECT_DIR/writable"
chmod -R 755 "$PROJECT_DIR/public/uploads"
chmod -R 755 "$PROJECT_DIR/writable"

echo "✓ Directories created and permissions set"

echo ""
echo "🔧 Installing Puppeteer globally..."
npm install -g puppeteer --unsafe-perm=true --allow-root > /dev/null 2>&1
if [ $? -eq 0 ]; then
    echo "✓ Puppeteer installed globally"
else
    echo "⚠ Puppeteer global installation failed (will be installed locally by Browsershot)"
fi

echo ""
echo "🔧 Configuring PHP-FPM..."

# מצא את קובץ הקונפיגורציה של PHP-FPM
PHP_VERSION=$(php -r "echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;")
FPM_POOL_CONF="/etc/php/$PHP_VERSION/fpm/pool.d/www.conf"

if [ -f "$FPM_POOL_CONF" ]; then
    # בדוק אם כבר מוגדר PATH
    if ! grep -q "env\[PATH\]" "$FPM_POOL_CONF"; then
        echo "" >> "$FPM_POOL_CONF"
        echo "; Added by PDF dependencies installer" >> "$FPM_POOL_CONF"
        echo "env[PATH] = /usr/local/bin:/usr/bin:/bin" >> "$FPM_POOL_CONF"
        echo "env[TMP] = /tmp" >> "$FPM_POOL_CONF"
        echo "env[TMPDIR] = /tmp" >> "$FPM_POOL_CONF"
        echo "env[TEMP] = /tmp" >> "$FPM_POOL_CONF"
        echo "✓ PHP-FPM configuration updated"
        
        # אתחל PHP-FPM
        echo "   Restarting PHP-FPM..."
        systemctl restart php$PHP_VERSION-fpm
        echo "✓ PHP-FPM restarted"
    else
        echo "✓ PHP-FPM already configured"
    fi
else
    echo "⚠ PHP-FPM config not found at $FPM_POOL_CONF"
fi

echo ""
echo "🧪 Testing Chrome installation..."

# נסה להריץ Chrome
TEST_OUTPUT=$(sudo -u $PHP_USER $CHROME_PATH --headless --disable-gpu --dump-dom https://www.google.com 2>&1)

if echo "$TEST_OUTPUT" | grep -q "<html"; then
    echo "✓ Chrome can run in headless mode successfully"
else
    echo "⚠ Chrome test failed. Output:"
    echo "$TEST_OUTPUT" | head -10
fi

echo ""
echo "================================"
echo "✅ Installation Complete!"
echo "================================"
echo ""
echo "Installed components:"
echo "  • Node.js: $(node --version)"
echo "  • NPM: $(npm --version)"
echo "  • Chrome: $CHROME_PATH"
echo "  • PHP extensions: GD, cURL, mbstring"
echo ""
echo "Next steps:"
echo "1. Run 'composer install' in your project directory"
echo "2. Run 'php check_pdf_requirements.php' to verify all requirements"
echo "3. Try generating a PDF through your application"
echo ""
echo "If you still have issues, check the logs:"
echo "  • PHP-FPM logs: /var/log/php$PHP_VERSION-fpm.log"
echo "  • Application logs: $PROJECT_DIR/writable/logs/"
echo ""
echo "For more troubleshooting, see: devDoc/PDF_GENERATION_TROUBLESHOOTING.md"
echo ""
