# Age Verification Suite with Session Management

## Overview

This is an advanced facial age verification system with secure session management, featuring:

- **Ultra-modern UI** with extensive CSS animations and effects
- **Secure session-based verification** with 15-minute expiry
- **164-character complex verification IDs** with multiple security parameters
- **2-year age range estimation** with AI-powered analysis
- **3-second capture countdowns** for optimal user experience

## How It Works

### 1. Session Creation (`index.html`)
- User enters an identifier (name/email)
- System generates a 164-character verification ID
- Creates multiple URL parameters for security
- Session valid for exactly 15 minutes
- Redirects to verification page with complex URL

### 2. Verification Process (`estimate.html`)
- Validates session exists and hasn't expired
- Guides user through 3 facial captures (center, left, right)
- 3-second countdowns between captures
- AI analysis with 2-year age range results
- Session marked as used after completion

### 3. Security Features
- **Complex Verification IDs**: 164 characters with special characters
- **Multiple URL Parameters**: 8+ security parameters per session
- **Time-limited Sessions**: Exactly 15 minutes validity
- **Single-use Sessions**: Cannot be reused after verification
- **Parameter Validation**: All security parameters must match

## File Structure

```
security/
├── index.html              # Session creation page
├── estimate.html           # Verification page
├── create_session.php      # Creates new sessions
├── validate_session.php    # Validates existing sessions
├── mark_session_used.php   # Marks sessions as used
├── sessions/               # Session storage directory
├── script.js               # Frontend logic
├── estimate.php            # Age estimation backend
└── process_estimate.php    # AI processing
```

## API Endpoints

### POST `/create_session.php`
Creates a new verification session.

**Request:**
```json
{
  "identifier": "John Doe"
}
```

**Response:**
```json
{
  "success": true,
  "verification_id": "Complex164CharID...",
  "verification_url": "vid=...&ts=...&nonce=...&hash=...&sig=...&token=...&seq=...&ver=...",
  "expires_in": 900
}
```

### POST `/validate_session.php`
Validates a session from URL parameters.

**Request:**
```json
{
  "vid": "verification_id",
  "ts": "timestamp",
  "nonce": "nonce",
  "hash": "hash",
  "sig": "signature",
  "token": "token",
  "seq": "sequence",
  "ver": "version"
}
```

**Response:**
```json
{
  "valid": true,
  "session": {
    "id": "session_id",
    "identifier": "John Doe",
    "expires_at": 1234567890,
    "time_remaining": 850
  }
}
```

## Usage

1. **Start here**: Open `index.html`
2. **Create session**: Enter identifier and submit
3. **Get redirected**: To `estimate.html` with complex URL
4. **Verify**: Complete the facial capture process
5. **Results**: Get 2-year age range estimation

## Security Notes

- Sessions expire after 15 minutes
- Each session can only be used once
- Complex IDs prevent guessing/brute force
- All parameters must match for validation
- Session files are cleaned up on expiry

## Technical Features

- **Ultra-extensive CSS**: 1000+ lines of advanced styling
- **Complex animations**: Multiple keyframe animations
- **Responsive design**: Works on all devices
- **Accessibility**: Reduced motion support
- **Dark mode**: Automatic theme detection
- **Particle effects**: Floating background elements
- **Glassmorphism**: Modern UI effects</content>
<parameter name="filePath">/home/NolanI/web/polarisone.astroyds.com/public_html/security/README.md