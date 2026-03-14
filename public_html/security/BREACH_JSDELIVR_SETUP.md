# Breach by Astroyds - JSDelivr CDN Setup Guide

## Quick Start

This is the new fully-local version of Breach that runs entirely on the user's device using `file:///` protocol, with dynamic content loaded from JSDelivr CDN.

## Architecture

```
User's Computer
├── Breach.html (fully local - file:/// protocol)
│   └── Loads CSS, JS, Config from JSDelivr CDN
│       └── Dynamically loads content with cache-busting
```

## Setup Instructions

### Step 1: Upload Files to GitHub

You need to host the CDN files on GitHub so JSDelivr can serve them:

1. Create a new GitHub repository (e.g., `breach-cdn` or `astroyds-breach`)
2. Upload these three files to the repo:
   - `breach-styles.css`
   - `breach-launcher.js`
   - `breach-config.json`

3. Your GitHub repo structure should look like:
```
your-github-username/your-repo-name/
├── cdn-files/
│   ├── breach-styles.css
│   ├── breach-launcher.js
│   └── breach-config.json
```

### Step 2: Update Configuration URLs

Once you have your GitHub repo, update the HTML files with your GitHub username and repo name.

**In `breach-launcher.html` (line ~11):**
```javascript
const CDN_BASE = 'https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/';
```

**In `breach-launcher.js` (line ~8):**
```javascript
const CDN_BASE = 'https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/';
```

**Also update this line in the JavaScript (inside `generateLauncherHTML()`):**
```javascript
const CDN_BASE = 'https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/';
```

### Step 3: Test the Setup

1. Visit the download page: `/security/breach-download.html`
2. Click "Download" to get `Breach.html`
3. Open the downloaded file locally (file:/// protocol)
4. The page should load CSS and JS from JSDelivr CDN
5. Configuration should load from JSDelivr CDN

## File Locations After Download

When a user opens the downloaded HTML file, the file path looks like:
```
file:///Users/username/Downloads/Breach.html
```

All resources (CSS, JS, Config) are loaded from:
```
https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/breach-*.js
https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/breach-*.css
https://cdn.jsdelivr.net/gh/YOUR_GITHUB_USERNAME/YOUR_REPO_NAME@latest/cdn-files/breach-*.json
```

## Cache Busting

Every resource is fetched with a unique cache-buster to ensure fresh content:
```
https://cdn.jsdelivr.net/gh/user/repo@latest/cdn-files/breach-launcher.js?v=<64randomchars>
```

This ensures:
- No browser cache is used
- No CDN cache is used
- Fresh content always loads

## How to Update Content

### Update Target URL

Edit `breach-config.json` in your GitHub repo:
```json
{
  "version": "1.0.0",
  "targetUrl": "https://new-url-here.example.com/",
  "cacheBuster": true,
  "updateFrequency": "real-time"
}
```

Commit and push to GitHub. Changes appear immediately (within seconds) on next page load due to cache-busting.

### Update Styling

Edit `breach-styles.css` in your GitHub repo and commit. Changes appear immediately on next page load.

### Update Logic

Edit `breach-launcher.js` in your GitHub repo and commit. Changes appear immediately on next page load.

## Updating the Launcher Download

When you want to distribute an updated launcher with new GitHub URLs:

1. Update the GitHub URLs in `breach-download.html` (the URL you host on your server)
2. Users download the new `Breach.html` file
3. The new file has updated GitHub URLs embedded

## User Flow

1. User visits: `https://your-domain.com/security/breach-download.html`
2. User clicks "Download"
3. Gets: `Breach.html` (completely local HTML file)
4. User opens `Breach.html` from their Downloads folder
5. File loads CSS/JS from JSDelivr CDN (with cache-busting)
6. All resources loaded from GitHub via JSDelivr
7. Welcome screen displays
8. User enters passcode
9. Iframe opens with target URL from config

## Benefits

✅ **No Server Required**: File runs purely locally (`file:///`)
✅ **Content Updates**: Change GitHub files and updates appear immediately
✅ **Cache Bypass**: 64-character random tokens prevent all caching
✅ **No Installation**: Users just open the HTML file
✅ **Works on Chromebooks**: Works in any browser that supports local files
✅ **Fully Offline**: Except for CDN fetches (optional fallback included)
✅ **Easy Updates**: Just edit files in GitHub repo

## JSDelivr CDN Details

JSDelivr is a free CDN that serves files from GitHub:
- URL Format: `https://cdn.jsdelivr.net/gh/username/repo@version/path/to/file`
- `@latest` tag automatically serves the latest version
- Supports cache-busting with query strings
- No authentication required
- Instant updates when you push to GitHub

## Troubleshooting

### Content Not Loading
- Check the browser console for CORS errors
- Verify GitHub repo files are publicly accessible
- Confirm CDN_BASE URLs are correct in HTML files
- Try hard-refresh (Ctrl+Shift+R)

### Passcode Not Working
- Ensure exact passcode: `144.126.135.9`
- Check for leading/trailing spaces
- Use "Copy Passcode" button to ensure accuracy

### Iframe Not Opening
- Verify target URL in `breach-config.json` is correct
- Ensure target domain allows iframe embedding
- Check browser console for security warnings

### GitHub Repo Not Found
- Verify repo is public
- Check username and repo name spelling
- Ensure `cdn-files/` directory exists in repo

## Security Notes

- All files are client-side only
- No data collection on server
- localStorage used only for download tracking
- All fetch operations use no-cache headers
- Passcode is client-side validated (for security, verify server-side in production)

## Version History

### v2.0.0 (Current - JSDelivr CDN)
- Fully local file execution
- JSDelivr CDN for all resources
- 64-character cache busting
- GitHub-based distribution
- No server requirements

### v1.0.0 (Previous - Server-based)
- Server-hosted resources
- Local CDN file serving
