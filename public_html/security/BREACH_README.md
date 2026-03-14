# Breach by Astroyds - Implementation Guide

## Overview

This is a complete implementation of the Breach application with a downloadable launcher for Chromebooks and other restricted environments. The system uses a CDN-based approach to ensure content updates are delivered dynamically.

## File Structure

```
security/
├── breach-download.html          # Download page (website where users get the launcher)
├── breach-launcher.html          # The downloadable HTML file (launcher)
├── cdn-serve.php                 # PHP server for CDN file delivery with no-cache
└── cdn-files/
    ├── breach-styles.css         # Styling (loaded from CDN)
    ├── breach-launcher.js        # JavaScript logic (loaded from CDN)
    └── breach-config.json        # Configuration with target URL
```

## Files Description

### 1. `breach-download.html`
**Purpose**: The main website where users download the Breach launcher

**Features**:
- Beautiful gradient design with "Breach by Astroyds" branding
- Download button to fetch the launcher HTML
- Open button to launch the downloaded file (uses localStorage to track)
- Features list showing benefits
- No-cache headers to ensure fresh content

**How It Works**:
1. User visits the page
2. Clicks "Download" button
3. Fetches `breach-launcher.html` from the CDN with cache-busting query string (`?v=<random64chars>`)
4. Saves the file to user's device as `Breach.html`
5. Records download status in localStorage
6. "Open" button becomes enabled
7. User can click "Open" to launch the file directly

### 2. `breach-launcher.html`
**Purpose**: The downloadable launcher file that works on Chromebooks

**Features**:
- Welcome screen with age verification info (10-18 years old)
- Facial recognition age verification warning
- Passcode verification screen
- Secure iframe launcher
- All CSS and JavaScript loaded from CDN (with cache-busting)
- No-cache headers ensure fresh content always loads

**Screens**:
1. **Welcome Screen**: Shows Breach branding and service info
2. **Passcode Screen**: User must paste the correct passcode (144.126.135.9)
3. **Loading Screen**: Brief loading animation
4. **Iframe**: Opens in about:blank window with fullscreen iframe to the target URL

### 3. CDN Files Directory

#### `breach-styles.css`
- Complete styling for the application
- Responsive design for mobile and desktop
- Animations and transitions
- Gradient backgrounds and modern UI elements

#### `breach-launcher.js`
- Core application logic
- Screen management (show/hide screens)
- Passcode validation
- Configuration loading from CDN
- Cache-busting for all resources
- Iframe window creation
- Keyboard support (Enter key)

#### `breach-config.json`
- Contains the target URL: `https://deiufhsfneibnxsidk.loca.lt/`
- Version information
- **To update the target URL**: Simply edit this file with the new URL
- Changes take effect immediately (no cache)

### 4. `cdn-serve.php`
**Purpose**: Serves CDN files with proper no-cache headers

**Features**:
- Sets Cache-Control headers: `no-cache, no-store, must-revalidate`
- Sets Pragma: no-cache
- Appropriate Content-Type for each file
- File sanitization for security
- Can be used to serve files without direct HTTP access

## How It Works

### Complete User Flow

1. **User visits download page** (`breach-download.html`)
   - Page displays beautifully with Breach branding
   - Download button visible

2. **User clicks Download**
   - Page fetches `breach-launcher.html` with cache-busting: `?v=<64randomchars>`
   - File downloads as `Breach.html`
   - LocalStorage records download
   - Open button becomes enabled

3. **User clicks Open or downloads file manually**
   - Launcher HTML opens (either in new window or from downloads)
   - Page fetches CSS and JavaScript from CDN with cache-busting
   - Fetches configuration from `breach-config.json`

4. **Welcome screen appears**
   - Shows Breach branding and welcome message
   - Lists features and service info
   - Shows age requirement (10-18 years)
   - Mentions facial recognition verification

5. **User clicks Launch**
   - Switches to passcode screen
   - Shows passcode: `144.126.135.9`
   - User must copy and paste exact passcode

6. **User enters passcode**
   - Real-time validation as user types
   - Input field changes color (green for correct, red for wrong)
   - Submit button only enabled when correct passcode entered

7. **User submits passcode**
   - Brief loading screen shown
   - New window opens with about:blank URL
   - Fullscreen iframe loads target URL from config
   - Opens: `https://deiufhsfneibnxsidk.loca.lt/`

## Cache Busting Strategy

All resources use cache-busting to ensure fresh content:

**In `breach-download.html`**:
```javascript
const randomId = generateRandomString(64);
const cdnUrl = `/security/cdn-files/breach-launcher.html?v=${randomId}`;
```

**In `breach-launcher.html`**:
```javascript
<link rel="stylesheet" href="/security/cdn-files/breach-styles.css?v=CACHE_BUST">
<script src="/security/cdn-files/breach-launcher.js?v=CACHE_BUST"></script>
```

**In JavaScript**:
```javascript
fetch(`/security/cdn-files/breach-config.json?v=${randomId}`, {
    cache: 'no-store',
    headers: {
        'Cache-Control': 'no-cache, no-store, must-revalidate'
    }
});
```

## Updating Content

### Update Target URL
Edit `/security/cdn-files/breach-config.json`:
```json
{
  "version": "1.0.0",
  "targetUrl": "https://new-url-here.example.com/",
  "cacheBuster": true,
  "updateFrequency": "real-time"
}
```

Changes take effect **immediately** - no cache to clear.

### Update Styling
Edit `/security/cdn-files/breach-styles.css`
- Changes appear next time the launcher loads
- Cache-busting ensures fresh CSS

### Update Logic
Edit `/security/cdn-files/breach-launcher.js`
- Changes appear next time the launcher loads
- Cache-busting ensures fresh JavaScript

## Security Features

1. **No Cache Headers**: All files served with no-cache headers
2. **Cache Busting**: Random 64-character strings appended to all URLs
3. **Content-Type Headers**: Proper headers prevent MIME sniffing
4. **Passcode Protection**: Required passcode before accessing the iframe
5. **Age Verification Notice**: Warns about facial recognition and age limits
6. **Iframe Isolation**: Opens in separate window (about:blank)

## Technical Details

### Query String Cache Busting
Every request includes: `?v=<64 random alphanumeric characters>`

Example: `/security/cdn-files/breach-launcher.js?v=aBc123XyZ...`

This ensures:
- Browser cache is bypassed
- CDN cache is bypassed
- Server returns fresh content

### No-Cache Headers
All files use these headers:
```
Cache-Control: no-cache, no-store, must-revalidate, max-age=0
Pragma: no-cache
Expires: 0
```

### Passcode
- **Exact passcode required**: `144.126.135.9`
- Real-time validation
- Color-coded feedback
- User must copy and paste

## Usage

### For Users

1. Visit: `/security/breach-download.html`
2. Click "Download" to save the launcher
3. Click "Open" or open the downloaded `Breach.html` file
4. Click "Launch Breach"
5. Copy the passcode shown
6. Paste passcode in the input field
7. Click "Continue"
8. New window opens with the application

### For Administrators

**To update the target URL**:
```bash
nano /security/cdn-files/breach-config.json
# Edit the targetUrl field
```

**To update styling**:
```bash
nano /security/cdn-files/breach-styles.css
```

**To update logic**:
```bash
nano /security/cdn-files/breach-launcher.js
```

Changes take effect immediately on the next page load.

## Browser Compatibility

- Chrome/Chromium ✓
- Firefox ✓
- Safari ✓
- Edge ✓
- Mobile browsers ✓

## Mobile Responsiveness

All pages are fully responsive and work on:
- Smartphones
- Tablets
- Chromebooks
- Desktop browsers

## Notes

- The iframe window uses `about:blank` to provide a fresh context
- No external tracking or analytics included
- All processing is client-side (browser-based)
- No user data is collected or stored on the server
- Cookies/localStorage used only for download tracking
- The exact URL in iframe can be changed by updating `breach-config.json`

## Troubleshooting

### Downloads Not Working
- Check browser popup blocker settings
- Ensure JavaScript is enabled
- Clear browser cache and try again

### Passcode Not Accepting
- Ensure exact match: `144.126.135.9`
- Check for leading/trailing spaces
- Copy again using the "Copy Passcode" button

### Iframe Not Loading
- Check if target URL is accessible
- Verify `breach-config.json` has correct URL
- Ensure iframe domain allows embedding
- Check browser console for errors

### Content Not Updating
- Hard refresh page (Ctrl+Shift+R or Cmd+Shift+R)
- Clear browser cache
- Check CDN files were actually modified
- Verify no intermediary cache is interfering

## Version History

### v1.0.0 (Initial Release)
- Complete Breach launcher implementation
- CDN-based content delivery
- Passcode protection
- Welcome/verification screens
- Responsive design
- Cache-busting mechanism
