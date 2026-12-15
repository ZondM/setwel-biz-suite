/**
 * Posting JSON to setwelbusiness.co.za from the desktop app.
 *
 * Uses Electron's net.fetch first: it is Chrome's own network stack, so it follows the
 * Windows/Mac proxy settings and trusts the same certificates as the browser (antivirus
 * "HTTPS scanning" and company firewalls otherwise make the app look offline while
 * Chrome works). Falls back to Node's fetch, then explains in plain words what failed.
 */
let electronNet = null;
try {
  electronNet = require('electron').net;
} catch {
  /* not running inside Electron (tests) */
}

/** Plain-words reason for a network failure, so support can tell DNS, security software and real outages apart. */
function explain(err) {
  const text = String((err && (err.cause?.code || err.code || err.message)) || err || '');
  if (/NAME_NOT_RESOLVED|ENOTFOUND|EAI_AGAIN|NXDOMAIN/i.test(text)) {
    return "This computer's internet provider can't find setwelbusiness.co.za (a DNS problem, common on rain). Set the computer's or router's DNS to 8.8.8.8 and 1.1.1.1, then try again.";
  }
  if (/CERT|SSL|TLS|self.signed|UNABLE_TO_VERIFY|unable to get local issuer/i.test(text)) {
    return 'Security software on this computer is blocking the secure connection to Setwel. Allow setwelbusiness.co.za in your antivirus or firewall (or switch off its HTTPS scanning), then try again.';
  }
  if (/TIMED_OUT|TimeoutError|ETIMEDOUT|aborted/i.test(text)) {
    return 'Setwel did not answer in time. Check the internet connection and try again.';
  }
  if (/PROXY|TUNNEL/i.test(text)) {
    return "This network's proxy is blocking Setwel. Ask whoever manages the network to allow setwelbusiness.co.za.";
  }
  if (/INTERNET_DISCONNECTED|NETWORK_CHANGED|ENETUNREACH|ECONNREFUSED|ECONNRESET/i.test(text)) {
    return 'No internet connection. Please try again when you are online.';
  }
  return `Could not reach Setwel (${text.slice(0, 80) || 'unknown network error'}). Please WhatsApp us on 082 082 9050.`;
}

/** POST JSON. Resolves {status, data} when the server answers; throws Error(plain reason) when it can't be reached. */
async function postJson(url, body, timeoutMs) {
  const opts = () => ({
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
    signal: AbortSignal.timeout(timeoutMs),
  });
  let res;
  let firstError = null;
  if (electronNet?.fetch) {
    try {
      res = await electronNet.fetch(url, opts());
    } catch (err) {
      firstError = err;
    }
  }
  if (!res) {
    try {
      res = await fetch(url, opts());
    } catch (err) {
      throw new Error(explain(firstError || err));
    }
  }
  const data = await res.json().catch(() => ({}));
  return { status: res.status, data };
}

module.exports = { postJson, explain };
