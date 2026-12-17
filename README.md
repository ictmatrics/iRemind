# iRemind — Google Calendar SMS Appointment Reminders (via Android Phone)

iRemind is a three-piece appointment reminder system for **Google Calendar™** that dispatches automated SMS reminders directly from your own **Android smartphone** (appearing natively inside **Google Messages**), complete with reusable templates, multi-reminder scheduling, exact delivery times, Google Maps navigation links, one-click Google Meet links, and client Confirm / Cancel attendance tracking.

---

## Architecture

| Piece | Directory | Purpose |
| :--- | :--- | :--- |
| **1. Backend Server** | `backend/` | PHP 8.3+ API & Web App (SQLite by default, MySQL-ready). Stores accounts, templates, appointments, reminder queues, and hosts public Confirm / Cancel (`/r/{token}`) pages. |
| **2. Google Calendar Add-on** | `calendar-addon/` | Google Apps Script Workspace Add-on appearing in the right-hand sidebar of Google Calendar. |
| **3. Android Companion App** | `android-companion/` | Lightweight Kotlin Android app that pairs with your iRemind backend and sends due SMS through your phone's SIM (visible in Google Messages). |

---

## Quick Start

### Step 1: Run the PHP Backend (`backend/`)

1. Review `backend/.env` and set `APP_URL` to your public HTTPS URL (e.g., `https://iremind.yourdomain.com`) when deploying online, or `http://localhost:8080` for local testing.
   - SQLite (`storage/iremind.sqlite`) is created and migrated automatically on first request.
   - To use MySQL instead, set `DB_CONNECTION="mysql"` in `backend/.env`, fill in `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and import `backend/Schema.sql` (replacing `AUTOINCREMENT` with `AUTO_INCREMENT`).
2. Start locally with PHP's built-in server (or point Laragon / Apache document root to `backend/public_html`):
   ```powershell
   php -S 127.0.0.1:8080 -t e:\Webserver\iRemind\backend\public_html
   ```
3. Open `http://127.0.0.1:8080` in your browser and create your iRemind account to get your:
   - **API Key** (`irm_...`) — for the Google Calendar Add-on
   - **Pairing Code** (`XXXX-XXXX`) — for the Android Companion App

---

### Step 2: Deploy the Google Calendar Add-on (`calendar-addon/`)

1. Go to [script.google.com](https://script.google.com) and create a new project named **iRemind**.
2. In **Project Settings**, enable **"Show `appsscript.json` manifest file in editor"**.
3. Copy the contents of each file from `calendar-addon/` into the Apps Script project:
   - `appsscript.json`
   - `Config.gs`
   - `ApiClient.gs`
   - `EventHelper.gs`
   - `Cards.gs`
   - `Code.gs`
4. Click **Deploy → Test deployments → Install** to install iRemind immediately into your own Google Calendar right-hand sidebar.
5. Open Google Calendar, click the **iRemind** icon on the right sidebar → **Settings**, and enter your **Backend URL** (must be HTTPS for Apps Script `UrlFetchApp`) and **API Key**.

---

### Step 3: Build & Pair the Android Companion App (`android-companion/`)

1. Open `e:\Webserver\iRemind\android-companion` in **Android Studio** (JDK 17 / Android SDK 34).
2. Connect your Android smartphone via USB (with USB Debugging enabled) and click **Run** (or build a debug APK via **Build → Build Bundle(s) / APK(s) → Build APK(s)** and install it on your phone).
3. Grant **SMS** and **Notification** permissions when prompted.
4. Enter your **iRemind Backend URL** and the **8-character Pairing Code** from the iRemind Dashboard (or Calendar Sidebar → Settings → Generate Phone Pairing Code), then tap **Pair This Phone**.
5. Keep the **SMS Relay** active — due reminders are polled every 30 seconds and sent via your SIM, appearing automatically in **Google Messages**.

---

## Template Placeholders

Use any of these placeholders in custom messages or reusable templates:

- `{{sender_name}}` — Your configured Sender Label / Business Name
- `{{client_name}}` — Client name
- `{{event_title}}` — Calendar appointment title
- `{{date}}` — Appointment date (formatted in event timezone)
- `{{time}}` — Appointment time (formatted in event timezone)
- `{{location}}` — Event location text
- `{{maps_link}}` — Auto-generated Google Maps navigation URL
- `{{video_link}}` — Google Meet / video conference URL
- `{{instructions}}` — Special instructions
- `{{rsvp_link}}` — Unique client Confirm / Cancel URL

---

## Running Backend Verification Tests

```powershell
php e:\Webserver\iRemind\backend\tests\smoke_test.php
```
