# PHP Security Server - Port 3005

## ✅ Status: RUNNING

The original PHP-based Age Verification Security System is now running as a PHP server on **port 3005**.

## 🚀 Quick Start

### Start the Server

```bash
cd /home/NolanI/web/polarisone.astroyds.com
./security-server.sh
```

Or manually:
```bash
cd /home/NolanI/web/polarisone.astroyds.com/public_html/security
php -S localhost:3005
```

### Access the Application

- **Homepage**: http://localhost:3005/index.html
- **Age Verification**: http://localhost:3005/estimate.html
- **Breach Download**: http://localhost:3005/breach-download.html

## 🛠️ Configuration

### Server Details
- **Location**: `/home/NolanI/web/polarisone.astroyds.com/public_html/security`
- **Port**: 3005
- **Runtime**: PHP 8.3.30 CLI
- **Type**: Built-in PHP Development Server

### Available Endpoints

#### API Routes
- `POST /api/check_client` - Validate client credentials
- `POST /api/register_user` - Register new user
- `POST /api/login_user` - Authenticate user
- `POST /api/create_session` - Create verification session
- `POST /api/validate_session` - Validate session
- `POST /api/mark_session_used` - Mark session as used
- `POST /api/verify_auth_code` - Verify auth code
- `POST /api/estimate` - Age estimation
- `GET /api/estimate?job_id=xxx` - Poll job status

#### Static Pages
- `/` → `index.html`
- `/index.html` → Main portal
- `/estimate.html` → Age verification
- `/breach-download.html` → Breach download page
- `/breach-launcher.html` → Breach launcher

## 📂 Project Structure

```
security/
├── index.php                    # Entry point (routing)
├── router.php                   # Optional advanced router
├── *.php                        # API endpoints
├── *.html                       # Static pages
├── *.js                         # JavaScript files
├── *.css                        # Stylesheets
├── jobs/                        # Job queue directory
├── temp_images/                 # Temporary image storage
├── cdn-files/                   # CDN resources
├── *.json                       # Data files
└── php-server.log              # Server log file
```

## 📝 Data Files

All data is stored as JSON files:
- `client_credentials.json` - Registered clients
- `user_credentials.json` - User accounts
- `sessions.json` - Active sessions
- `auth_codes.json` - Auth verification codes

## 🔍 Testing

### Test Health
```bash
curl http://localhost:3005/index.html
```

### Test API
```bash
curl -X POST http://localhost:3005/api/check_client \
  -H "Content-Type: application/json" \
  -d '{"client_id":"test","redirect_url":"http://test.com"}'
```

### View Logs
```bash
tail -f /home/NolanI/web/polarisone.astroyds.com/public_html/security/php-server.log
```

## 🛑 Stop the Server

```bash
# Kill PHP server on port 3005
killall php

# Or specific kill
lsof -ti :3005 | xargs kill -9
```

## 📊 Monitoring

### Check if Server is Running
```bash
lsof -i :3005
ps aux | grep "php -S localhost:3005"
```

### View Real-time Logs
```bash
tail -f /home/NolanI/web/polarisone.astroyds.com/public_html/security/php-server.log
```

## ⚙️ Server Scripts

### Main Start Script
- **Location**: `/home/NolanI/web/polarisone.astroyds.com/security-server.sh`
- **Usage**: `./security-server.sh`
- **Features**: Auto-kills existing server, starts new one, verifies startup

## 🔧 Troubleshooting

### Port 3005 Already in Use
```bash
# Find and kill process using port 3005
lsof -ti :3005 | xargs kill -9

# Then restart server
./security-server.sh
```

### PHP Module Issues
The server uses only standard PHP with no special modules required.

### Checking Server Logs
```bash
cat /home/NolanI/web/polarisone.astroyds.com/public_html/security/php-server.log
```

## 🎯 Redirect URL Configuration

Default redirect URL is set to: `https://ageverifastro.serveousercontent.com`

This is configured in client credentials and can be updated in `client_credentials.json`.

## 📦 Requirements

- **PHP**: 8.3.30 or compatible
- **Port**: 3005 (must be available)
- **Disk Space**: Minimal (~20MB)
- **OS**: Linux/Unix-based systems

## 🔐 Security Notes

- This is a development server (PHP built-in)
- For production, use nginx or Apache
- All credentials stored in JSON (use proper DB in production)
- API endpoints accept POST requests
- CORS is handled by individual endpoints

## 🚀 Performance

The PHP built-in server is suitable for:
- Development environments
- Testing purposes
- Low-to-medium traffic applications
- Single-threaded request handling

For production, migrate to:
- **Nginx** + PHP-FPM
- **Apache** + mod_php  
- **Docker** containers

## 🔄 PM2 Integration (Optional)

To manage the server with PM2:

```bash
pm2 start security-server.sh --name security-php
pm2 save
pm2 startup
```

## 📞 Support

For issues:
1. Check logs: `tail -f php-server.log`
2. Verify port availability: `lsof -i :3005`
3. Test endpoint: `curl http://localhost:3005/`
4. Check PHP version: `php --version`

---

**Server Status**: ✅ OPERATIONAL ON PORT 3005

Last Updated: 2026-01-31
