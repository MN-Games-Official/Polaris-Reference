# Polaris Pilot - Comprehensive System Architecture & Documentation

Last Updated: March 14, 2026  
Version: 2.0  
Overview: Complete documentation of the application builder, submission system, ranking/promotion system, Roblox API integrations, AND Next.js/Vercel deployment guide.

---

## ⭐ NEW: Vercel Deployment Guide

**For AI Agent: See `aiprompt.md`**

A new comprehensive guide (`aiprompt.md`) has been created specifically for an AI code generation agent to build a production-ready Next.js 14+ application that can be deployed to Vercel.

### What's in aiprompt.md (3500+ lines)

The prompt is completely **self-contained** and does NOT require any files from this repository. It provides everything needed for an AI agent to create:

✅ **Complete Next.js Application** with:
- React 18 + TypeScript + Tailwind CSS
- Authentication system (sign up, sign in, password reset, email verification)
- Application Center (builder + list + AI generation via Abacus AI)
- Rank Center (builder + editor with role management)
- API Key Management (Roblox key upload + validation, Polaris key generation)
- User Profile & Settings pages
- Dashboard with stats and quick actions

✅ **Database Integration**:
- PostgreSQL Prisma ORM schema
- Connects to existing `polarisone` database (external)
- Full user, application, rank center, submission models

✅ **Roblox API Integration**:
- Cloud API v2 endpoints for user promotion
- Legacy API for role retrieval
- Complete implementation examples
- Error handling and retry logic

✅ **AI Integration**:
- Abacus AI (gemini-3-flash-preview model) for form generation
- Batch short-answer grading
- Streaming and non-streaming examples

✅ **Email System**:
- SMTP configuration for password reset and email verification
- Same credentials as existing system

✅ **Ready for Vercel**:
- Environment variable configuration
- Vercel.json setup
- Edge function compatibility
- Database connection pooling
- Performance optimization tips

✅ **Security**:
- Input validation (Zod schemas)
- JWT authentication with httpOnly cookies
- API key encryption (AES-256)
- CORS and rate limiting
- Security headers

✅ **Testing & Monitoring**:
- Jest + React Testing Library
- Playwright E2E tests
- Error logging patterns
- Performance monitoring tips

### How to Use aiprompt.md

1. **For an AI Code Generation Service** (Claude, ChatGPT, etc.):
   - Copy the entire `aiprompt.md` content
   - Provide it to your AI provider with request: "Build a Next.js application following this comprehensive prompt"
   - AI will generate production-ready code

2. **What You Get**:
   - Full project structure
   - All React components
   - All API routes
   - Database schema (Prisma)
   - Configuration files
   - Type definitions
   - Utility functions
   - Middleware and auth logic

3. **Next Steps After AI Generation**:
   - Install dependencies (`pnpm install`)
   - Set up `.env.local` with database URL and API keys
   - Run migrations (`pnpm prisma migrate dev`)
   - Start development server (`pnpm dev`)
   - Deploy to Vercel

### Key Differences: aiprompt.md vs This Repository

| Aspect | This Repository | aiprompt.md |
|--------|-----------------|------------|
| **Purpose** | Reference/legacy PHP implementation | New Next.js rewrite guide |
| **Target** | Understanding existing system | AI code generation |
| **Framework** | PHP 8 + vanilla JS | Next.js 14 + React + TypeScript |
| **Deployment** | Traditional server | Vercel (serverless) |
| **AI Provider** | Featherless (Mistral/Qwen) | Abacus AI (Gemini-3-Flash) |
| **Database | Same (PostgreSQL) | Same (PostgreSQL polarisone) |
| **Self-Contained** | No (references files) | Yes (fully standalone prompt) |

---

## Table of Contents
1. [Vercel/Next.js Deployment Guide (aiprompt.md)](#-new-vercel-deployment-guide)
2. [Legacy PHP System Architecture Overview](#system-architecture-overview)
3. [Frontend Scripts](#frontend-scripts)
4. [Backend API Endpoints](#backend-api-endpoints)
5. [Roblox API Integration](#roblox-api-integration)
6. [Application Management Flow](#application-management-flow)
7. [Submission & Grading System](#submission--grading-system)
8. [Promotion System](#promotion-system)
9. [Supporting Services](#supporting-services)
10. [Data Formats](#data-formats)

---

## System Architecture Overview

The Polaris Pilot system is a comprehensive Roblox group management and application system that enables users to:

1. **Create Applications**: Build custom forms with questions using an intuitive web builder
2. **Deploy Applications**: Embed applications in Roblox game universes
3. **Accept Submissions**: Process user responses via web interface
4. **Grade Submissions**: Use AI to grade short-answer questions automatically
5. **Promote Users**: Automatically promote applicants in Roblox groups to specified ranks

### High-Level Flow

```
User Login → Builder Interface → Create/Edit Application → Save Application
    ↓
Applicant submits via /public_html/auth/rank.php → AI Grades Answers
    ↓
If Pass → Promote User via Roblox API → Update Roblox Group Rank
```

---

## Frontend Scripts

### 1. `public_html/builder.php`
**Purpose**: Main server-side view rendering for the Application Builder UI  
**Authentication**: Requires logged-in user (session-based)  
**Session Variables Used**:
- `$_SESSION['user_id']` - Current authenticated user ID
- `$_SESSION['user_name']` - Current user's display name

**Key Features**:
- Enforces login via redirect to `/auth/login.php`
- Exposes `window.CURRENT_USER` object to JavaScript containing:
  ```javascript
  {
    id: <user_id>,
    name: <user_name>
  }
  ```
- Renders three-panel UI:
  - **Sidebar**: Application list, form metadata input
  - **Builder Area**: Question editor with drag-and-drop support
  - **Preview Panel**: Real-time form preview
- Embeds Polaris Pilot widget (AI assistant)
- Loads CSS and JavaScript dependencies

**Output**: HTML5 document with embedded Tailwind CSS and custom styling

---

### 2. `public_html/assets/js/builder.js`
**Purpose**: Client-side application builder logic  
**Type**: ES6 Class-based JavaScript (AppBuilder)

**Core Class**: `AppBuilder`

**Constructor Properties**:
```javascript
{
  currentApp: {
    id: null,
    name: '',
    description: '',
    group_id: '',
    target_role: '',  // e.g., "rank: 218" or "groups/7/roles/98765"
    pass_score: 70,   // Percentage required to pass
    style: {
      primary_color: '#ff4b6e',
      secondary_color: '#1f2933'
    },
    questions: []
  },
  questions: [],
  draggedElement: null,
  saving: false,
  generating: false,
  MAX_SHORT_ANSWERS: 3,  // Maximum 3 short-answer questions allowed
  SHORT_ANSWER_MIN: 10,  // Minimum 10 characters for short answer
  SHORT_ANSWER_MAX: 300  // Maximum 300 characters for short answer
}
```

**Key Methods**:

#### `init()`
- Initializes builder on page load
- Displays current user info from `window.CURRENT_USER`
- Sets up theme toggle, event listeners, color swatches
- Loads application list from server
- Updates live preview

#### `setupEventListeners()`
- Binds UI buttons:
  - `#new-app-btn` → `createNewApp()`
  - `#save-app-btn` → `saveApp()`
  - `#polaris-send-prompt` → `_sendPolarisPrompt()`
  - `#polaris-suggest-structure` → `_suggestStructure()`
  - `#polaris-import-btn` → Form import flow
- Sets up live preview bindings

#### `async loadAppList()`
**Endpoint Called**: `/api/index.php?action=listApps`
**Authentication**: Implicitly session-based
**Response Format**:
```javascript
{
  ok: true,
  apps: [
    { id: '...', name: '...', description: '...' },
    ...
  ]
}
```

#### `async loadApp(id)`
**Endpoint Called**: `/api/index.php?action=loadApp&id=<app_id>`
**Response Format**:
```javascript
{
  ok: true,
  app: {
    id: '...',
    name: '...',
    description: '...',
    group_id: '...',
    target_role: '...',
    pass_score: 70,
    style: { primary_color: '...', secondary_color: '...' }
  },
  questions: [ /* question objects */ ]
}
```

#### `async saveApp()`
**Endpoint Called**: `/api/index.php?action=saveApp` (POST)
**Authentication**: Session-based (creator_id populated from `$_SESSION['user_id']`)
**Payload**:
```javascript
{
  app: {
    id: '<app_id>',
    name: '<name>',
    description: '<description>',
    group_id: '<group_id>',
    target_role: '<target_role>',
    pass_score: 70,
    style: { primary_color: '...', secondary_color: '...' }
  },
  questions: [ /* question array */ ],
  style: { /* style object */ }
}
```

**Validation**:
- Enforces maximum 3 short-answer questions
- Required fields: name, description, group_id
- Pass score: 0-100 range

**Server Action**: 
- Serializes to `.astappcnt` format (custom DSL)
- Stores in `/private/storage/apps/` or `/private/data/apps/`
- Sets `creator_id` from session (server-side, not from client)

#### `deleteQuestion(index)`
- Removes question at specified index
- Updates preview immediately

#### `updatePreview()`
- Renders real-time form preview in right panel
- Updates styling from current app config

#### `async _sendPolarisPrompt()`
**Purpose**: AI-powered form generation via Polaris Pilot  
**Calls Endpoint**: `/api/index.php?action=generateForm` (POST)
**Payload**:
```javascript
{
  name: '<app_name>',
  description: '<description>',
  group_id: '<group_id>',
  rank: '<target_rank>',
  questions: <number>,
  vibe: '<tone>',
  primary_color: '<hex_color>',
  secondary_color: '<hex_color>',
  instructions: '<free_form_prompt>'
}
```

**AI Processing**:
- Uses Featherless AI API (Mistral-7B or Qwen3-8B model)
- Generates JSON form structure
- Appends generated form to chat panel
- Provides import/merge options

#### `_renderPolarisImportControls(form)`
- Shows "Import (Replace)" button
- Shows "Merge Questions" button
- Let user choose how to integrate generated form

---

### 3. `public_html/assets/js/builder.ai.js`
**Purpose**: Polaris widget bindings and fallback AI implementation  
**Type**: Self-executing function expression (IIFE)

**Key Functions**:

#### `appendChat(text, who = 'bot')`
- Appends message to `#polaris-chat` element
- Automatically formats with timestamp
- Scrolls to bottom

#### `async internalSendPrompt()`
**Fallback Implementation**: Used when main builder isn't loaded
**Endpoint**: `/api/index.php?action=generateForm` (POST)
**Collects Form Data From**:
- `#polaris-app-name` - Application name
- `#polaris-app-description` - Description
- `#polaris-group-id` - Roblox group ID
- `#polaris-target-rank` - Target rank number
- `#polaris-questions-count` - Number of questions to generate
- `#polaris-vibe` - Form tone/style
- `#polaris-primary-color` - Primary color hex
- `#polaris-secondary-color` - Secondary color hex
- `#polaris-prompt` - Custom instructions

#### `async sendPrompt()`
**Smart Delegation**:
1. If `window.appBuilder` exists and implements `_sendPolarisPrompt`, delegates to it
2. Otherwise falls back to `internalSendPrompt()`

#### `renderImportControls(form)`
- Creates import UI for generated forms
- Replace vs. Merge options
- Delegated to `window.appBuilder._renderPolarisImportControls()` if available

#### `prefillFromBuilder()`
- Pre-fills Polaris form fields from current builder application
- Reads from AppBuilder's `currentApp` object

#### `function bind()`
- Wires all Polaris widget event listeners
- Calls on document ready

**Exposed API**:
```javascript
window._polarisAPI = {
  prefillFromBuilder: function,
  appendChat: function,
  renderImportControls: function
};
```

---

### 4. `public_html/assets/js/polaris-toggle.js`
**Purpose**: Polaris Pilot widget state management and mode switching  
**Type**: Event listener script (initializes on DOMContentLoaded)

**Widget Structure**:
- `#polaris-widget` - Main widget container (collapsed by default)
- `.polaris-panel` - Main panel
  - `.polaris-header` - Title and action buttons
  - `.polaris-body` - Two-column layout
    - `.polaris-left` - Form details input area
    - `.polaris-right` - Chat/preview area
  - `.polaris-header-actions` - Buttons (Edit Details, Close, Minimize)

**Key Functions**:

#### `detailsFilled()`
**Returns**: `true` if both `#polaris-app-name` and `#polaris-group-id` have values
**Purpose**: Determines if user can proceed to chat or must complete details

#### `setMode(mode)`
**Modes**:
- `'edit'` - Shows `.polaris-left` (form details input)
- `'chat'` - Shows `.polaris-right` (chat/preview)

**Implementation**: Updates `wrapper.classList` with `mode-edit` or `mode-chat`

#### `ensureSaveButton()`
- Ensures Save button exists in `.polaris-left`
- ID: `#polaris-save-details`
- Two variants:
  - **Primary**: "Save & Start Chat" - Saves then switches to chat mode
  - **Secondary**: "Save" - Just saves, stays in edit mode

#### `ensureEditHeaderButton()`
- Creates "✏️ Edit Details" button in header
- Visible when in chat mode
- Allows switching back to edit mode

#### `openWidget()`
**Logic**:
1. Adds `open` class, removes `collapsed`
2. Checks `detailsFilled()`:
   - If details missing → `setMode('edit')`
   - If details present → Load saved mode or default to 'chat'
3. Updates ARIA attributes for accessibility

#### `closeWidget()`
- Removes `open`, adds `collapsed`
- Hides panel

**Exposed API**:
```javascript
window.polarisWidget = {
  open: function,
  close: function,
  setMode: function,
  detailsFilled: function
};
```

---

## Backend API Endpoints

### 1. Core API Endpoint: `/public_html/index.php`
**Router Location**: `public_html/index.php`  
**Pattern**: Query/POST parameter routing with `?action=<action>`  
**Authentication**: Session-based (`$_SESSION['user_id']`)

#### `action=saveApp` (POST)
**URL**: `/api/index.php?action=saveApp`  
**Requires**: `POST` request with JSON body

**Request Parameters**:
```php
{
  "app": {
    "id": "optional_id_or_null",
    "name": "Application Name",
    "description": "...",
    "group_id": "123456",
    "target_role": "rank: 218",  // or "groups/groupId/roles/roleId"
    "pass_score": 70
  },
  "questions": [
    {
      "id": "q1",
      "type": "multiple_choice|short_answer|true_false",
      "text": "Question text",
      "options": [...],
      "correct_answer": "...",
      "max_score": 10
    }
  ],
  "style": {
    "primary_color": "#ff4b6e",
    "secondary_color": "#1f2933"
  }
}
```

**Response Success**:
```javascript
{
  ok: true,
  id: "<app_id>",
  message: "App saved successfully"
}
```

**Server Action**:
1. Validates login (calls `requireLoginOrFail()`)
2. Validates short-answer count (max 3)
3. Generates or uses provided app ID (sanitized)
4. Forces `creator_id` from `$_SESSION['user_id']` (security)
5. Creates AST (Abstract Syntax Tree) structure
6. Serializes to `.astappcnt` format
7. Writes to disk:
   - `/private/storage/apps/<id>.astappcnt` (preferred)
   - OR `/private/data/apps/<id>.astappcnt` (fallback)
8. Returns app ID for confirmation

**Validation**:
- Max 3 short-answer questions enforced by AppBuilder
- Short answers: 10-300 character range
- Required fields: name, description, group_id

---

#### `action=listApps` (GET)
**URL**: `/api/index.php?action=listApps`

**Response Format**:
```javascript
{
  ok: true,
  apps: [
    {
      "id": "app_id_1",
      "name": "App Name",
      "description": "Description",
      "creator_id": 123,  // Session user ID
      "created_at": "2026-03-14 10:30:00",
      "updated_at": "2026-03-14 11:20:00"
    }
  ]
}
```

**Server Implementation**:
- Requires login
- Reads from database (applications table) OR disk (`*.astappcnt` files)
- Filters to show only apps where `creator_id === $_SESSION['user_id']`

---

#### `action=loadApp` (GET)
**URL**: `/api/index.php?action=loadApp&id=<app_id>`

**Response Format**:
```javascript
{
  ok: true,
  app: {
    "id": "<app_id>",
    "name": "...",
    "description": "...",
    "group_id": "...",
    "target_role": "...",
    "pass_score": 70,
    "style": { "primary_color": "#...", "secondary_color": "#..." }
  },
  questions: [
    {
      "id": "q1",
      "type": "multiple_choice|short_answer|true_false",
      "text": "Question text",
      "options": ["Option 1", "Option 2"],
      "correct_answer": 0,
      "max_score": 10
    }
  ]
}
```

**Server Implementation**:
1. Requires login
2. Verifies requester owns app (creator_id check)
3. Parses `.astappcnt` file using `AstParser`
4. Returns deserialized application object

---

#### `action=deleteApp` (DELETE)
**URL**: `/api/index.php?action=deleteApp`  
**Method**: DELETE with JSON body `{"id": "<app_id>"}`

**Response**:
```javascript
{
  ok: true,
  message: "App deleted"
}
```

**Server Implementation**:
1. Requires login
2. Checks ownership (creator_id)
3. Deletes `.astappcnt` file from disk
4. Returns confirmation

---

#### `action=getConfig` (GET)
**URL**: `/api/index.php?action=getConfig`

**Purpose**: Get general system configuration

**Response**:
```javascript
{
  ok: true,
  config: {
    "pass_score_default": 70,
    "features": { "ai_generation": true, "batch_grading": true },
    "limits": { "max_short_answers": 3, "max_questions": 50 }
  }
}
```

---

#### `action=submitApplication` (POST)
**URL**: `/api/index.php?action=submitApplication`  
**Method**: POST

**Request**:
```javascript
{
  "app_id": "<app_id>",
  "applicant_id": 12345,  // Roblox user ID
  "membership_id": 98765,  // Roblox group membership ID (optional)
  "answers": {
    "q1": "answer text",
    "q2": ["option_index"],  // or single index for multiple choice
    "q3": true  // for true/false
  }
}
```

**Response on Success**:
```javascript
{
  ok: true,
  passed: true,
  score: 85,
  max_score: 100,
  feedback: "Congratulations! You passed!",
  promotion: {
    success: true,
    message: "User promoted to rank X"
  }
}
```

**Server Processing Flow**:
1. **Load Application**: Fetch app_id configuration from storage
2. **Extract Questions**: Parse questions and answers
3. **Grade Submission**:
   - Multiple Choice: Score automatically (correct_answer comparison)
   - True/False: Score automatically
   - Short Answer: **Batch grade via AI** if multiple short answers present
4. **Calculate Total Score**: Sum all question scores, calculate percentage
5. **Determine Pass/Fail**: Compare against `pass_score` threshold
6. **Promote User** (on pass): Call [`/auth/rank.php`](#authrank-php)

---

#### `action=generateForm` (POST)
**URL**: `/api/index.php?action=generateForm`  
**Method**: POST

**Request Parameters**:
```javascript
{
  "name": "Application Name",
  "description": "Short description",
  "group_id": "123456",
  "rank": "218",  // Target rank number
  "questions": 6,  // Number of questions to generate
  "vibe": "professional|casual|technical",
  "primary_color": "#ff4b6e",
  "secondary_color": "#1f2933",
  "instructions": "Custom generation instructions (optional)"
}
```

**Response on Success**:
```javascript
{
  ok: true,
  form: {
    "name": "Generated App Name",
    "description": "...",
    "questions": [
      {
        "type": "multiple_choice",
        "text": "Generated question?",
        "options": ["Option 1", "Option 2", "Option 3"],
        "correct_answer": 0,
        "max_score": 10
      }
    ]
  }
}
```

**Server Implementation** (via `PolarisPilot` class):
1. Validates API key configured: `Env::get('FEATHERLESS_API_KEY')`
2. Builds generation prompt with all parameters
3. Calls Featherless AI API:
   - **Endpoint**: `https://api.featherless.ai/v1/completions`
   - **Model**: `mistralai/Mistral-7B-Instruct-v0.2` (configurable)
   - **Max Tokens**: 1200
   - **Temperature**: 0.1 (low randomness)
4. Extracts JSON from response
5. Normalizes question format
6. Returns form structure to client

---

### 2. Authentication Endpoint: `/public_html/auth/rank.php`
**Purpose**: Main submission grading and user promotion endpoint  
**Method**: POST  
**Authentication**: Session-based OR API key header

**Request Body**:
```javascript
{
  "action": "grade_and_promote",
  "app_id": "app_id_123",
  "applicant_id": 12345,  // Roblox user ID
  "membership_id": 98765,  // Roblox group membership ID
  "answers": {
    "q1": "short answer text",
    "q2": ["Option 1", "Option 2"],
    "q3": true
  }
}
```

**Authentication Methods** (in priority order):
1. **Session**: `$_SESSION['user_id']` must be set
2. **API Key Header**: 
   - Header: `X-API-Key` or `X-Polaris-API-Key`
   - Value: Encrypted API key from `api_keys` table
   - Server decrypts and matches to user account

**Response on Success**:
```javascript
{
  ok: true,
  passed: true,
  total_score: 85,
  max_score: 100,
  breakdown: {
    "q1": { "score": 10, "max": 10, "type": "multiple_choice", "feedback": "Correct" },
    "q2": { "score": 7.5, "max": 10, "type": "short_answer", "feedback": "Good effort" },
    "q3": { "score": 2.5, "max": 10, "type": "short_answer", "feedback": "Needs improvement" }
  },
  promotion: {
    success: true,
    group_id: 123456,
    user_id: 12345,
    rank_id: 218,
    message: "Promoted to Group Moderator"
  }
}
```

**Response on Failure**:
```javascript
{
  ok: false,
  passed: false,
  total_score: 35,
  max_score: 100,
  feedback: "Unfortunately, you did not pass. Please try again.",
  promotion: null
}
```

**Server Processing** (detailed):

1. **Validate Authentication**:
   ```php
   if (empty($_SESSION['user_id'])) {
       // Try API key header
       $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_SERVER['HTTP_X_POLARIS_API_KEY'] ?? null;
       // Validate API key and get user_id
   }
   ```

2. **Load Application Config**:
   - Query database table `applications` for app_id
   - Fallback: Parse `.astappcnt` file if DB record missing
   - Extract questions, scoring rules, pass_score threshold

3. **Grade Short-Answer Questions** (Batch Processing):
   - Collects all short-answer items
   - Calls `FeatherlessGrader::gradeShortAnswersBatch()`
   - **Endpoint**: `https://api.featherless.ai/v1/completions`
   - **Payload**: Batch grading prompt with all Q&A pairs
   - Receives JSON response with scored results
   - Example grading prompt:
     ```
     You are an objective grader for Roblox group application questions.
     
     ITEM 0 (id=q1)
     Max score: 10
     Question: What is a good team player?
     Answer: Someone who works well with others
     Criteria: Must mention collaboration and communication
     
     ITEM 1 (id=q2)
     Max score: 10
     Question: Why do you want to join?
     Answer: I enjoy playing with the community
     
     Return only JSON: { "results": [ {"id":"q1","score":8,"feedback":"..."}, ... ] }
     ```

4. **Calculate Total Score**:
   - Sum all question scores (auto-graded + AI-graded)
   - Compare against `pass_score` percentage threshold
   - Generate detailed breakdown

5. **Promote User on Pass**:
   - If `passed === true`:
     - Extract owner's Roblox API key from `users.roblox_api_encrypted`
     - Decrypt using application's crypto utilities
     - Create `PromotionService` instance with key
     - Call `promoteUser($group_id, $applicant_id, $target_rank)`
     - Handle promotion result
   
   - If `passed === false`:
     - Skip promotion
     - Return failure message

**Error Handling**:
- Invalid app_id → 404 error
- Applicant not member of group → Error response
- AI grading unavailable → Provisional scores returned
- Promotion fails → Recorded but doesn't fail overall submission

---

### 3. Rank Center Promotion: `/public_html/api/rank_from_center.php`
**Purpose**: Promote user from Rank Center triggered by Roblox (gamepass purchase)  
**Method**: POST  
**Called From**: Roblox game server script (in-game)

**Request Body**:
```javascript
{
  "rank_center_id": "center_file_id",
  "user_id": 12345,  // Roblox user ID
  "gamepass_id": 987654  // Gamepass ID purchased
}
```

**Processing Flow**:
1. **Load Rank Center Config**:
   - Read from `/private/storage/rank-centers/<rank_center_id>`
   - Parse using `RnkParser` class
   - Extract creator_id, group_id, ranks array

2. **Match Gamepass**:
   - Search ranks array for matching gamepass_id
   - Extract corresponding rank_id

3. **Get Creator's Roblox API Key**:
   - Query `users` table: `SELECT roblox_api_encrypted FROM users WHERE id = :creator_id`
   - Decrypt using crypto utilities

4. **Promote User**:
   - Create `PromotionService` with decrypted API key
   - Call `promoteUser($group_id, $user_id, $rank_id)`

5. **Return Result**:
   ```javascript
   {
     ok: true,
     message: "User promoted successfully"
   }
   ```
   OR
   ```javascript
   {
     ok: false,
     error: "Reason for failure"
   }
   ```

---

### 4. Rank Center Builder: `/public_html/rank-center-builder.php`
**Purpose**: Display rank merchandise in Roblox game with LocalScript Luau code  
**Requires**: User login, user's Roblox API key stored in database

**Server Actions**:
1. Validates session: `$_SESSION['user_id']`
2. Retrieves user object
3. Queries `users` table for `roblox_api_encrypted` key
4. Queries `api_keys` table for user's Polaris API key (if set)
5. Generates LocalScript Lua code that:
   - Creates GUI in player screen
   - Displays all available ranks with prices
   - Handles rank purchase buttons
   - Makes HTTP requests to game-pass purchase endpoints (Roblox economy)

**Exposed to Lua**:
```javascript
const selectedRanks = [ /* ranks from UI */ ];
const robloxApiKey = "<?= htmlspecialchars($robloxKey, ENT_QUOTES) ?>";
```

**Generated Lua Code Capabilities**:
- Creates beautiful ScreenGui UI
- Lists rank frames with:
  - Rank name and description
  - Price display
  - "Buy for X Robux" button
- Listeners on purchase buttons
- HTTP requests to Roblox Commerce API for transactions

---

## Roblox API Integration

### Roblox Cloud API (Modern v2)

#### Endpoint: Get User Group Membership
**URL**: `https://apis.roblox.com/cloud/v2/groups/{groupId}/memberships`  
**Method**: GET  
**Headers**:
```
x-api-key: <ROBLOX_API_KEY>
```

**Query Parameters**:
```
maxPageSize=1
filter=user=='users/{userId}'
```

**Response Format**:
```javascript
{
  "groupMemberships": [
    {
      "path": "groups/123456/memberships/987654",
      "user": "users/12345",
      "role": "groups/123456/roles/99513316",
      "joinedAt": "2026-01-15T10:30:00Z"
    }
  ]
}
```

**Used In**: `PromotionService::getMembership()` - Validates user is member before promotion

---

#### Endpoint: Update User Role in Group
**URL**: `https://apis.roblox.com/cloud/v2/groups/{groupId}/memberships/{membershipId}`  
**Method**: PATCH  
**Headers**:
```
x-api-key: <ROBLOX_API_KEY>
Content-Type: application/json
```

**Request Body**:
```javascript
{
  "role": "groups/{groupId}/roles/{roleId}"
}
```

**Response**:
- **200 OK**: Successfully promoted
- **4xx/5xx**: Error (see response body)

**Error Handling**:
```php
if (strpos($result['message'], 'Cannot change the role') !== false) {
    // User already has target role - treat as success
    $result['success'] = true;
    $result['message'] = 'User already has the target role';
}
```

**Used In**: `PromotionService::updateMembershipRole()` - Actually promotes user

---

### Roblox Legacy APIs

#### Endpoint: Get Group Roles
**URL**: `https://groups.roblox.com/v1/groups/{groupId}/roles`  
**Method**: GET  
**Headers**: None required (public endpoint)

**Response Format**:
```javascript
{
  "roles": [
    {
      "id": 99513316,
      "name": "Group Moderator",
      "rank": 218,
      "memberCount": 5
    },
    {
      "id": 99513315,
      "name": "Member",
      "rank": 1,
      "memberCount": 1000
    }
  ]
}
```

**Mapping**: Creates rank → role_id map:
```php
$map[218] = 99513316;  // Maps rank number to role ID
```

**Used In**: 
- `PromotionService::getRolesMap()` - Get all ranks for a group
- `rank.php` - Normalize target rank before promotion

---

#### Endpoint: Create Game Pass
**URL**: `https://apis.roblox.com/game-passes/v1/universes/{universeId}/game-passes`  
**Method**: POST  
**Headers**:
```
x-api-key: <ROBLOX_API_KEY>
Content-Type: multipart/form-data; boundary=----FormBoundary...
```

**Body** (multipart):
- `name` - Game pass name
- `description` - Game pass description
- `imageFile` - PNG image (form-data file)
- `isForSale` - Boolean
- `price` - Robux price
- `isRegionalPricingEnabled` - Boolean

**Response**:
```javascript
{
  "gamePassId": 12345678,
  "name": "Premium Rank",
  "description": "...",
  "price": 100
}
```

**Used In**: `PromotionService::createGamePass()` - Creates rank purchase passes

---

## Application Management Flow

### 1. Create New Application

```
User clicks "+ New Application" button in builder.php
    ↓
AppBuilder.createNewApp() initializes empty currentApp object
    ↓
User fills in:
  - Name
  - Description  
  - Group ID (target Roblox group)
  - Target Role (rank: 218 or groups/7/roles/99513316)
  - Pass Score (70-100)
  - Primary/Secondary Colors
    ↓
User adds questions via showQuestionModal():
  - Type: multiple_choice | short_answer | true_false
  - Text
  - Options (for multiple choice)
  - Correct answer
  - Max score per question
    ↓
User drags to reorder questions (drag-and-drop)
    ↓
User clicks "💾 Save" button
    ↓
AppBuilder.saveApp() POST to /api/index.php?action=saveApp
    ↓
Server validates & serializes to .astappcnt
    ↓
Response: { ok: true, id: "new_app_id" }
```

### 2. Edit Existing Application

```
User clicks app in sidebar list
    ↓
AppBuilder.loadApp(id) GET /api/index.php?action=loadApp&id=...
    ↓
Server parses .astappcnt, returns deserialized structure
    ↓
AppBuilder.currentApp is populated
    ↓
User modifies questions/settings
    ↓
User clicks Save
    ↓
Same as Create flow (updates existing .astappcnt)
```

### 3. Generate Form via AI (Polaris Pilot)

```
User enters app details in left navigation
    ↓
User clicks "Ask Polaris" → _sendPolarisPrompt()
    ↓
Sends:
  - name, description, group_id
  - target_rank (number)
  - questions (count)
  - vibe (style tone)
  - colors
  - custom instructions (optional)
    ↓
POST /api/index.php?action=generateForm
    ↓
Server calls Featherless AI API:
  curl -X POST https://api.featherless.ai/v1/completions
  Headers: Authorization: Bearer FEATHERLESS_API_KEY
  Body: { model, prompt, max_tokens, temperature }
    ↓
AI generates JSON form structure
    ↓
Server extracts JSON, normalizes questions
    ↓
Returns: { form: { name, questions: [...] } }
    ↓
AppBuilder displays generated form in chat panel
    ↓
User clicks "Import (Replace)" or "Merge Questions"
    ↓
AppBuilder.importGeneratedForm(form, { replace })
    ↓
Updates currentApp with generated questions
```

---

## Submission & Grading System

### 1. Submission Flow (Frontend → Backend)

```
Applicant opens embedded application form in Roblox game/website
    ↓
Applicant answers all questions:
  - Multiple Choice: Selects one option
  - Short Answer: Types 10-300 character response
  - True/False: Selects true or false
    ↓
Applicant clicks "Submit Application"
    ↓
JavaScript sends POST /api/index.php?action=submitApplication
Body:
{
  "app_id": "...",
  "applicant_id": <roblox_user_id>,
  "membership_id": <optional>,
  "answers": {
    "q1": "multiple choice answer",
    "q2": "short answer text",
    "q3": true
  }
}
```

### 2. Grading System (Server-Side)

#### For Multiple Choice & True/False:
```php
// Automatic grading - no AI needed
foreach ($questions as $q) {
    if ($q['type'] === 'multiple_choice') {
        $score = ($answers['qX'] === $q['correct_answer']) ? $q['max_score'] : 0;
    } elseif ($q['type'] === 'true_false') {
        $score = ($answers['qX'] === $q['correct_answer']) ? $q['max_score'] : 0;
    }
}
```

#### For Short Answer (Batch via AI):
```php
// Collect all short answer questions
$shortAnswerItems = [];
foreach ($questions as $q) {
    if ($q['type'] === 'short_answer') {
        $shortAnswerItems[] = [
            'id' => $q['id'],
            'question' => $q['text'],
            'answer' => $answers[$q['id']],
            'criteria' => $q['grading_criteria'] ?? '',
            'max_score' => $q['max_score']
        ];
    }
}

// If multiple short answers, batch grade in single API call
if (count($shortAnswerItems) > 1) {
    $grader = new FeatherlessGrader();
    $results = $grader->gradeShortAnswersBatch($shortAnswerItems);
    // Results: { 'q1': { score: 8, feedback: '...' }, 'q2': { score: 6, feedback: '...' } }
} else if (count($shortAnswerItems) === 1) {
    // Single short answer
    $item = $shortAnswerItems[0];
    $result = $grader->gradeShortAnswer(
        $item['question'],
        $item['answer'],
        $item['criteria'],
        $item['max_score']
    );
}
```

### 3. Featherless AI Grading API

**Endpoint**: `https://api.featherless.ai/v1/completions`

**Headers**:
```
Content-Type: application/json
Authorization: Bearer <FEATHERLESS_API_KEY>
```

**Request Body** (Batch Example):
```javascript
{
  "model": "Qwen/Qwen3-8B",
  "prompt": "You are an objective grader...\n\nITEM 0 (id=q1)\nMax score: 10\nQuestion: What is teamwork?\nAnswer: Working together\nCriteria: Mention collaboration\n\n...\n\nReturn ONLY JSON: {\"results\": [{\"id\":\"q1\",\"score\":8,\"feedback\":\"...\"}, ...]}"
  "max_tokens": 2000,
  "temperature": 0.7
}
```

**Response Format**:
```javascript
{
  "choices": [
    {
      "text": "{\"results\": [{\"id\":\"q1\",\"score\":8.0,\"feedback\":\"Good answer about teamwork\"}, {\"id\":\"q2\",\"score\":6.5,\"feedback\":\"Partial credit for mentioning collaboration\"}]}"
    }
  ]
}
```

**Extraction & Parsing**:
```php
// Extract JSON candidate from response text
$candidate = extractJsonCandidate($resp);
// Parse JSON
$parsed = json_decode($candidate, true);
// Extract results array
$results = $parsed['results'] ?? [];
```

### 4. Score Calculation

```php
$total_score = 0;
$max_score = 0;

foreach ($grades as $qid => $result) {
    $total_score += $result['score'];
    $max_score += $result['max_score'];
}

$percentage = ($max_score > 0) ? ($total_score / $max_score) * 100 : 0;

$passed = $percentage >= $app['pass_score'];  // e.g., 70
```

### 5. Pass/Fail Response

**On Pass**:
```javascript
{
  ok: true,
  passed: true,
  total_score: 85,
  max_score: 100,
  message: "Congratulations! You passed!",
  promotion: {
    success: true,
    group_id: 123456,
    rank_id: 218
  }
}
```

**On Fail**:
```javascript
{
  ok: true,
  passed: false,
  total_score: 45,
  max_score: 100,
  message: "You did not pass. Please try again.",
  promotion: null
}
```

---

## Promotion System

### 1. Automatic Promotion (On Pass)

```
Applicant submits application
    ↓
Server grades submission
    ↓
Score >= pass_score threshold?
    ↓ YES
Load application config:
  - group_id: "123456"
  - target_role: "rank: 218" or "groups/123456/roles/99513316"
    ↓
Fetch app owner's Roblox API key:
  SELECT roblox_api_encrypted FROM users WHERE id = creator_id
    ↓
Decrypt key using crypto utilities
    ↓
Create PromotionService($decryptedKey)
    ↓
Call promoteUser($group_id, $applicant_id, $target_rank)
    ↓
Service normalizes target_rank:
  - "rank: 218" → getRolesMap() → 99513316 (role ID)
  - "groups/123456/roles/99513316" → Extract 99513316
  - Plain number 218 → Check if rank or role ID
    ↓
Call Roblox API:
  PATCH /apis.roblox.com/cloud/v2/groups/123456/memberships/98765
  Body: { "role": "groups/123456/roles/99513316" }
    ↓
Response 200? → Success
    ↓
Return promotion result to client
```

### 2. PromotionService Class Details

**Location**: `/private/src/PromotionService.php`

**Constructor**:
```php
public function __construct(string $apiKey) {
    $this->apiKey = $apiKey;
}
```

**Methods**:

#### `getMembership($groupId, $userId)`
**Purpose**: Check if user is member and get membership path

**Process**:
```php
// Build request to Cloud API
$url = "https://apis.roblox.com/cloud/v2/groups/{$groupId}/memberships?maxPageSize=1&filter=" . urlencode("user=='users/{$userId}'");

// Make request with x-api-key header
curl -X GET $url -H "x-api-key: $apiKey"

// Check response HTTP 200
// Extract path: "groups/123456/memberships/987654"
```

**Returns**:
```php
[
  'path' => 'groups/123456/memberships/987654',
  'role' => 'groups/123456/roles/99513316'
]
// or null if user not a member
```

---

#### `getRolesMap($groupId)`
**Purpose**: Get all ranks in group → IDs mapping

**API Call**:
```
GET https://groups.roblox.com/v1/groups/{$groupId}/roles
(No auth required - public endpoint)
```

**Returns**:
```php
[
  1 => 99513315,     // rank 1 → role ID
  218 => 99513316,   // rank 218 → role ID  
  255 => 99513317    // rank 255 → role ID
]
```

---

#### `promoteUser($groupId, $userId, $targetRank)`
**Purpose**: Main promotion method

**Logic**:
```php
1. Get membership via getMembership()
   - If not member → return failure
   
2. Get roles map via getRolesMap()

3. Normalize $targetRank:
   - If "groups/123/roles/99513316" → extract 99513316
   - If rank number "218" → map via rolesMap to 99513316
   - If already role ID 99513316 → use directly

4. Call updateMembershipRole() with extracted role ID

5. Return success/failure
```

---

#### `updateMembershipRole($groupId, $membershipPath, $targetRoleId)`
**Purpose**: Execute the actual PATCH request to update role

**API Call**:
```
PATCH https://apis.roblox.com/cloud/v2/groups/{groupId}/memberships/{membershipId}

Headers:
  x-api-key: <ROBLOX_API_KEY>
  Content-Type: application/json

Body:
  { "role": "groups/{groupId}/roles/{targetRoleId}" }
```

**Response**:
- **200**: Success
- **400**: Invalid parameters
- **401**: Unauthorized (bad API key)
- **403**: Forbidden (not enough permissions)

**Error Handling**:
```php
if (strpos($message, 'Cannot change the role') !== false) {
    // User already has this role - treat as success
    return ['success' => true, 'message' => 'User already has target role'];
}
```

---

### 3. Rank Center Promotion (Gamepass-Triggered)

**Flow**:
```
Player purchases gamepass in Roblox game
    ↓
Roblox game server script triggers HTTP POST to /api/rank_from_center.php
Body:
{
  "rank_center_id": "center_config_id",
  "user_id": 12345,
  "gamepass_id": 987654
}
    ↓
Server loads rank center config from disk
    ↓
Parses .rnkcntpolar file via RnkParser
    ↓
Matches gamepass_id to find target rank_id
    ↓
Gets creator's Roblox API key
    ↓
Calls PromotionService.promoteUser()
    ↓
Returns JSON: { ok: true, message: "Promoted" }
```

---

## Supporting Services

### 1. Featherless Grader Class
**File**: `/private/src/FeatherlessGrader.php`

**Purpose**: Grade short-answer questions via AI

**Configuration** (from `.env`):
```
FEATHERLESS_API_KEY=sk_...
FEATHERLESS_BASE_URL=https://api.featherless.ai/v1
FEATHERLESS_MODEL=Qwen/Qwen3-8B
FEATHERLESS_MAX_TOKENS=2000
FEATHERLESS_TEMPERATURE=0.7
```

**Methods**:

#### `gradeShortAnswer($questionText, $answerText, $gradingCriteria, $maxScore)`
**Single Question Grading**

**Prompt Template**:
```
You are an objective grader for student short-answer questions.

QUESTION:
{questionText}

STUDENT ANSWER:
{answerText}

CRITERIA:
{gradingCriteria}

Evaluate the answer on a scale of 0-{maxScore} points.
Return ONLY this JSON:
{ "score": <number>, "feedback": "<brief explanation>" }
```

**Returns**:
```php
[
  'score' => 8.5,
  'max_score' => 10,
  'feedback' => 'Good answer, mentions key points',
  'raw' => '<raw API response>'
]
```

---

#### `gradeShortAnswersBatch($items)`
**Batch Grading (Multiple Questions)**

**Input Format**:
```php
[
  [
    'id' => 'q1',
    'question' => 'What is teamwork?',
    'answer' => 'Working together effectively',
    'criteria' => 'Must mention collaboration',
    'max_score' => 10
  ],
  [
    'id' => 'q2',
    'question' => 'Why join our team?',
    'answer' => 'I want to contribute',
    'criteria' => '',
    'max_score' => 10
  ]
]
```

**Prompt Template**:
```
You are an objective grader for Roblox group applications.
Grade each short-answer question.

ITEM 0 (id=q1)
Max score: 10
Question: What is teamwork?
Answer: Working together effectively
Criteria: Must mention collaboration

ITEM 1 (id=q2)  
Max score: 10
Question: Why join our team?
Answer: I want to contribute

Return ONLY JSON:
{ "results": [ {"id":"q1","score":8,"feedback":"Good"}, {"id":"q2","score":7,"feedback":"..."} ] }
```

**Returns**:
```php
[
  'q1' => ['score' => 8.0, 'feedback' => 'Good answer', 'max_score' => 10],
  'q2' => ['score' => 7.0, 'feedback' => 'Mentions desire but lacks specifics', 'max_score' => 10]
]
```

---

### 2. Polaris Pilot Class
**File**: `/private/src/PolarisPilot.php`

**Purpose**: AI-powered form generation

**Configuration**:
```
FEATHERLESS_API_KEY=sk_...
FEATHERLESS_BASE_URL=https://api.featherless.ai/v1
FEATHERLESS_MODEL=mistralai/Mistral-7B-Instruct-v0.2
```

**Method**: `generateForm($params)`

**Input Parameters**:
```php
[
  'name' => 'Application Name',
  'description' => 'Short description',
  'group_id' => '123456',
  'rank' => '218',
  'questions' => 6,
  'vibe' => 'professional',  // professional|casual|technical
  'primary_color' => '#ff4b6e',
  'secondary_color' => '#1f2933',
  'instructions' => 'Optional custom instructions'
]
```

**Generation Prompt** (simplified):
```
Create a Roblox group application form with these specifications:
- Name: {name}
- Description: {description}
- Target Group: {group_id}
- Target Rank: {rank}
- Number of Questions: {questions}
- Tone: {vibe}

Generate {questions} questions of varied types (multiple choice, short answer, true/false).
For each question, provide:
- type: "multiple_choice"|"short_answer"|"true_false"
- text: the question
- options: array of options (if multiple choice)
- correct_answer: the right answer
- max_score: 10

Return ONLY valid JSON:
{
  "form": {
    "name": "{name}",
    "questions": [ ... ]
  }
}
```

**AI Model**: Mistral-7B (lightweight, fast)

**Returns**:
```php
[
  'success' => true,
  'form' => [
    'name' => 'Generated Application',
    'questions' => [
      [
        'type' => 'multiple_choice',
        'text' => 'What is your experience level?',
        'options' => ['Beginner', 'Intermediate', 'Advanced', 'Expert'],
        'correct_answer' => 2,
        'max_score' => 10
      ],
      ...
    ]
  ]
]
```

---

### 3. AST Parser & Serializer

**Purpose**: Parse and generate `.astappcnt` file format (custom DSL)

**Format Example**:
```
APP {
  id: "app_id_123";
  name: "Leadership Application";
  description: "Join our leadership ranks";
  group_id: "123456";
  target_role: "rank: 218";
  pass_score: "70";
}

STYLE {
  primary_color: "#ff4b6e";
  secondary_color: "#1f2933";
}

QUESTION "q1" TYPE "multiple_choice" {
  text: "What makes a good leader?";
  options: "Vision|Integrity|Teamwork|Communication";
  correct_answer: "3";
  max_score: "10";
}

QUESTION "q2" TYPE "short_answer" {
  text: "Describe your leadership experience";
  max_score: "10";
  grading_criteria: "Must demonstrate team management skills";
}

QUESTION "q3" TYPE "true_false" {
  text: "Leadership requires delegation";
  correct_answer: "true";
  max_score: "10";
}
```

**Parsing**:
```php
$parser = new AstParser();
$config = $parser->parse($content);
// Returns associative array with 'app', 'style', 'questions' keys
```

**Serialization**:
```php
$serializer = new AstSerializer();
$content = $serializer->serialize($config);
// Converts array back to .astappcnt format
```

---

## Data Formats

### 1. Application Object Structure

```javascript
{
  id: "245c6ff98b01628393e2aa4e4561eb4f",
  name: "Group Moderator Application",
  description: "Apply to become a group moderator",
  group_id: "123456",
  target_role: "rank: 218",  // OR "groups/123456/roles/99513316"
  pass_score: 70,  // Percentage (0-100)
  creator_id: 42,  // User ID who created app
  created_at: "2026-03-01 10:30:00",
  updated_at: "2026-03-14 15:45:00",
  style: {
    primary_color: "#ff4b6e",
    secondary_color: "#1f2933"
  },
  questions: [ /* see Question Object */ ]
}
```

### 2. Question Object Structure

```javascript
{
  id: "q1",
  type: "multiple_choice|short_answer|true_false",
  text: "What qualities make a good moderator?",
  
  // For multiple_choice:
  options: [
    "Fairness",
    "Communication",  
    "Leadership",
    "Patience"
  ],
  correct_answer: 2,  // 0-indexed: option index
  
  // For short_answer:
  grading_criteria: "Should mention at least two qualities",
  
  // For true_false:
  correct_answer: true,
  
  // All types:
  max_score: 10
}
```

### 3. Submission Object Structure

```javascript
{
  app_id: "245c6ff98b01628393e2aa4e4561eb4f",
  applicant_id: 12345,  // Roblox user ID
  membership_id: 98765,  // Roblox group membership ID
  submitted_at: "2026-03-14 16:00:00",
  answers: {
    q1: 2,  // multiple choice: option index
    q2: "I believe fairness and clear communication are essential",  // short answer
    q3: true  // true/false
  },
  score: 85,
  max_score: 100,
  passed: true,
  grades: {
    q1: {
      type: "multiple_choice",
      score: 10,
      max_score: 10,
      feedback: "Correct"
    },
    q2: {
      type: "short_answer",
      score: 7.5,
      max_score: 10,
      feedback: "Good coverage of key qualities"
    },
    q3: {
      type: "true_false",
      score: 10,
      max_score: 10,
      feedback: "Correct"
    }
  }
}
```

### 4. Rank Center Object Structure (`.rnkcntpolar` format)

```javascript
{
  creator_id: 42,
  group_id: 123456,  // Target Roblox group
  universe_id: 9876543,  // Game universe ID
  name: "Premium Membership Store",
  ranks: [
    {
      rank_id: 218,
      gamepass_id: 987654,
      name: "Premium Member",
      description: "Get exclusive perks",
      price: 100,  // Robux
      is_for_sale: true,
      regional_pricing: false
    },
    {
      rank_id: 219,
      gamepass_id: 987655,
      name: "VIP Member",
      description: "Get VIP treatment",
      price: 500,
      is_for_sale: true,
      regional_pricing: false
    }
  ]
}
```

---

## API Response Format Standard

### Success Response
```javascript
{
  ok: true,
  data: { /* response payload */ },
  message: "Optional success message"
}
```

### Error Response
```javascript
{
  ok: false,
  error: "Error message describing what went wrong",
  code: "ERROR_CODE"  // Optional error code
}
```

### Grading Response (Detailed)
```javascript
{
  ok: true,
  passed: true|false,
  total_score: 85,
  max_score: 100,
  percentage: 85,
  message: "Congratulations!|Unfortunately...",
  breakdown: {
    q1: {
      type: "multiple_choice",
      text: "Question text",
      score: 10,
      max_score: 10,
      feedback: "Correct answer"
    },
    q2: {
      type: "short_answer",
      text: "Question text",
      score: 7.5,
      max_score: 10,
      feedback: "Good but missing one detail"
    }
  },
  promotion: {
    success: true,
    group_id: 123456,
    user_id: 12345,
    rank_id: 218,
    rank_name: "Group Moderator",
    message: "You have been promoted!"
  }
}
```

---

## Security & Authentication

### Session-Based Authentication
- Enforced on all builder endpoints (`/public_html/builder.php`)
- All list/load/save/delete operations require `$_SESSION['user_id']`
- **Redirect on fail**: User sent to `/auth/login.php`

### API Key Authentication (For Programmatic Access)
- Stored encrypted in `api_keys` table: `encrypted_key` column
- Type: `'polaris'` for our system, `'roblox'` for Roblox API keys
- Decryption: Utilities in `/public_html/includes/crypto.php`
- **Headers**:
  - `X-API-Key: <key>`
  - `X-Polaris-API-Key: <key>`

### Creator ID Enforcement
- **Never sent from client** - Always populated from session
- At time of save, server forces: `creator_id = $_SESSION['user_id']`
- Prevents users from creating apps under other users' accounts

### Roblox API Key Management
- Stored encrypted: `users.roblox_api_encrypted`
- **Never exposed to frontend** - Remains server-side only
- Decrypted on-demand when promotion needed
- Each user has their own API key

---

## Configuration (.env Variables)

```bash
# Featherless AI API (Short-answer grading & form generation)
FEATHERLESS_API_KEY=sk_...
FEATHERLESS_BASE_URL=https://api.featherless.ai/v1
FEATHERLESS_MODEL=Qwen/Qwen3-8B  # or mistralai/Mistral-7B-Instruct-v0.2
FEATHERLESS_MAX_TOKENS=2000
FEATHERLESS_TEMPERATURE=0.7

# Database (if using DB for app storage instead of disk)
DB_HOST=localhost
DB_PORT=3306
DB_NAME=polarisone
DB_USER=root
DB_PASS=...

# Encryption keys
ENCRYPTION_KEY=...  # For encrypting API keys in database

# Application configuration
APP_NAME=PolarisONE
APP_URL=https://polarisone.astroyds.com
```

---

## Error Codes & Messages

| Code | Scenario | Message |
|------|----------|---------|
| `UNAUTHORIZED` | No session/API key | "Authentication required" |
| `FORBIDDEN` | Not app owner (creator_id mismatch) | "You do not own this application" |
| `NOT_FOUND` | App/question doesn't exist | "Application not found" |
| `INVALID_PAYLOAD` | Missing required fields | "Invalid request payload" |
| `GRADING_ERROR` | AI service unavailable | "Grading service unavailable" |
| `PROMOTION_ERROR` | Roblox API returned error | "Failed to promote user: {reason}" |
| `NOT_MEMBER` | User not in target group | "User is not a member of the group" |
| `RANK_NOT_FOUND` | Target rank doesn't exist | "Target rank does not exist in group" |

---

## Summary of Roblox API Endpoints Called

| Endpoint | Method | Purpose | Authentication |
|----------|--------|---------|-----------------|
| `https://apis.roblox.com/cloud/v2/groups/{groupId}/memberships` | GET | Check if user is group member | Roblox API Key (x-api-key) |
| `https://apis.roblox.com/cloud/v2/groups/{groupId}/memberships/{membershipId}` | PATCH | Promote user to new rank | Roblox API Key (x-api-key) |
| `https://groups.roblox.com/v1/groups/{groupId}/roles` | GET | Get all group roles/ranks | None (public) |
| `https://apis.roblox.com/game-passes/v1/universes/{universeId}/game-passes` | POST | Create gamepass for rank purchase | Roblox API Key (x-api-key) |

---

## Limitations & Known Constraints

1. **Short Answer Questions**: Maximum 3 per application
2. **Question Character Limits**: 
   - Short answer responses: 10-300 characters
3. **Pass Score**: 0-100 percentage range
4. **Simultaneous Submissions**: Server processes one at a time
5. **AI Availability**: If Featherless API unavailable, falls back to provisional scores
6. **Roblox API Rate Limiting**: Cloud API has rate limits; promotion may fail under load
7. **No Real-Time Updates**: Builder requires page reload to sync changes

---

**End of Documentation**  
For questions or updates, contact the development team.
