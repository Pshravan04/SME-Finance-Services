/**
 * SME Finance Services — Google Sheets lead receiver.
 *
 * SETUP (one time, ~3 minutes):
 * 1. Open the target sheet: https://docs.google.com/spreadsheets/d/1XrYX-F2D_uFgU4X3veKA31nGLml2t9ZIwmLBjKnRDVo/edit
 * 2. Extensions -> Apps Script.
 * 3. Delete the placeholder code, paste this whole file, and save.
 * 4. Set CONFIG.sheetName below to the exact tab name in your sheet (default: Sheet1).
 * 5. Deploy -> New deployment -> Web app:
 *      Execute as: Me
 *      Who has access: Anyone
 *    Click Deploy, authorise, and copy the /exec URL.
 * 6. Paste that /exec URL into lead-config.php as 'webhook_url'
 *    (or set LEAD_WEBHOOK_URL on the server).
 *
 * Row 1 of the sheet is treated as headers. If it is empty, the headers below
 * are written automatically. Columns are matched by name, so the order does
 * not matter.
 */

const CONFIG = {
  sheetName: 'Sheet1',
  headers: [
    'Submitted At',
    'Name',
    'Email',
    'Phone',
    'Business Type',
    'State',
    'Form',
    'Best Time To Call',
    'Message',
    'Source',
    'Project',
  ],
};

// Incoming keys from send.php -> accepted header variations in the sheet.
const FIELD_ALIASES = {
  submitted_at: ['submittedat', 'timestamp', 'submitted time', 'date', 'time'],
  name: ['name', 'fullname', 'full name', 'contact name', 'customer name'],
  email: ['email', 'emailaddress', 'email id', 'emailid'],
  phone: ['phone', 'mobile', 'phonenumber', 'mobilenumber', 'contact number'],
  business_type: ['businesstype', 'business type', 'business', 'industry'],
  state: ['state', 'location', 'region'],
  form: ['form', 'formsource', 'form source', 'form name'],
  time_to_call: ['timetocall', 'time to call', 'best time to call', 'preferred time', 'call time'],
  message: ['message', 'enquiry', 'enquiry details', 'query', 'notes'],
  source: ['source', 'leadsource', 'lead source', 'website'],
  project: ['project', 'campaign', 'page'],
};

function doGet() {
  return ContentService.createTextOutput('SME Finance Services lead webhook is live.')
    .setMimeType(ContentService.MimeType.TEXT);
}

function doPost(e) {
  try {
    const lock = LockService.getScriptLock();
    lock.waitLock(15000);
    try {
      const data = parsePayload(e);
      const ss = SpreadsheetApp.getActiveSpreadsheet();
      // Prefer the configured tab; otherwise fall back to the first tab so a
      // renamed tab never causes leads to land in a surprise new sheet.
      let sheet = CONFIG.sheetName ? ss.getSheetByName(CONFIG.sheetName) : null;
      if (!sheet) sheet = ss.getSheets()[0];
      if (!sheet) sheet = ss.insertSheet('Leads');

      let headers = getHeaders(sheet);
      if (headers.length === 0) {
        sheet.getRange(1, 1, 1, CONFIG.headers.length).setValues([CONFIG.headers]);
        headers = CONFIG.headers.slice();
      }

      sheet.appendRow(buildRow(headers, data));

      return jsonResponse({ ok: true, rows: sheet.getLastRow() });
    } finally {
      lock.releaseLock();
    }
  } catch (err) {
    return jsonResponse({ ok: false, error: String(err && err.message ? err.message : err) });
  }
}

function jsonResponse(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function normalize(value) {
  return String(value == null ? '' : value).toLowerCase().replace(/[^a-z0-9]/g, '');
}

function parsePayload(e) {
  const raw = e && e.postData && e.postData.contents ? String(e.postData.contents) : '';
  if (!raw) return {};

  try {
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
  } catch (jsonError) {
    // Fall back to form-encoded posts.
    const data = {};
    raw.split('&').forEach(function (pair) {
      const parts = pair.split('=');
      if (parts.length < 2) return;
      const key = decodeURIComponent(parts[0].replace(/\+/g, ' '));
      const value = decodeURIComponent(parts.slice(1).join('=').replace(/\+/g, ' '));
      if (key) data[key] = value;
    });
    return data;
  }
}

function getHeaders(sheet) {
  if (sheet.getLastRow() < 1) return [];
  const values = sheet.getRange(1, 1, 1, Math.max(1, sheet.getLastColumn())).getDisplayValues()[0];
  return values.map(function (v) { return String(v).trim(); });
}

function canonicalFor(header) {
  const h = normalize(header);
  for (const field in FIELD_ALIASES) {
    if (normalize(field) === h) return field;
    const aliases = FIELD_ALIASES[field];
    for (let i = 0; i < aliases.length; i++) {
      if (normalize(aliases[i]) === h) return field;
    }
  }
  return null;
}

function buildRow(headers, data) {
  const byKey = {};
  Object.keys(data).forEach(function (key) {
    byKey[normalize(key)] = data[key];
  });

  return headers.map(function (header) {
    const field = canonicalFor(header);
    const candidates = field ? [field].concat(FIELD_ALIASES[field]) : [header];

    for (let i = 0; i < candidates.length; i++) {
      const value = byKey[normalize(candidates[i])];
      if (value === undefined || value === null || String(value).trim() === '') continue;

      let text = String(value).trim();
      // send.php prefixes phone with an apostrophe to keep it as text.
      if (field === 'phone') text = text.replace(/^'/, '');
      return text;
    }
    return '';
  });
}
