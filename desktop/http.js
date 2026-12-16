/**
 * Posting JSON to setwelbusiness.co.za from the desktop app.
 *
 * Uses Electron's net.fetch first: it is Chrome's own network stack, so it follows the
 * Windows/Mac proxy settings and trusts the same certificates as the browser (antivirus
 * "HTTPS scanning" and company firewalls otherwise make the app look offline while
 * Chrome works). Falls back to Node's fetch, then explains in plain words what failed.
 */
const https = require('https');

const DNS_ERROR = /NAME_NOT_RESOLVED|ENOTFOUND|EAI_AGAIN|NXDOMAIN/i;
// Last-known address of setwelbusiness.co.za, used only if every DNS route fails.
// Safe: the secure connection still checks the certificate is for setwelbusiness.co.za.
const KNOWN_IPS = { 'setwelbusiness.co.za': '156.38.153.210' };
// Secure DNS lookups by IP address, so they work even when the provider's DNS is broken.
const DOH = [
  (n) => `https://1.1.1.1/dns-query?name=${n}&type=A`,
  (n) => `https://8.8.8.8/resolve?name=${n}&type=A`,
];

let electronNet = null;
try {
  electronNet = require('electron').net;
} catch {
  /* not running inside Electron (tests) */
}

/** Plain-words reason for a network failure, so support can tell DNS, security software and real outages apart. */
function explain(err) {
  const text = errText(err);
  if (DNS_ERROR.test(text)) {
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

function errText(err) {
  return String((err && (err.cause?.code || err.code || err.message)) || err || '');
}

function getJson(url, timeoutMs) {
  return new Promise((resolve, reject) => {
    const req = https.get(url, { headers: { accept: 'application/dns-json' }, timeout: timeoutMs }, (res) => {
      let raw = '';
      res.on('data', (c) => (raw += c));
      res.on('end', () => {
        try {
          resolve(JSON.parse(raw));
        } catch (e) {
          reject(e);
        }
      });
    });
    req.on('timeout', () => req.destroy(new Error('ETIMEDOUT')));
    req.on('error', reject);
  });
}

/** Find the server's address without the internet provider's DNS (Cloudflare / Google secure DNS, then last-known). */
async function resolveAround(host) {
  for (const make of DOH) {
    try {
      const j = await getJson(make(encodeURIComponent(host)), 8000);
      const a = (j.Answer || []).find((r) => r.type === 1 && /^\d+\.\d+\.\d+\.\d+$/.test(r.data));
      if (a) return a.data;
    } catch {
      /* try the next one */
    }
  }
  return KNOWN_IPS[host] || null;
}

/** POST to a fixed IP while still using (and checking the certificate of) the real host name. */
function postViaIp(url, ip, payload, timeoutMs) {
  const u = new URL(url);
  return new Promise((resolve, reject) => {
    const req = https.request(
      {
        method: 'POST',
        hostname: u.hostname,
        port: u.port || 443,
        path: u.pathname + u.search,
        servername: u.hostname,
        lookup: (_h, opts, cb) => (opts && opts.all ? cb(null, [{ address: ip, family: 4 }]) : cb(null, ip, 4)),
        headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) },
        timeout: timeoutMs,
      },
      (res) => {
        let raw = '';
        res.setEncoding('utf8');
        res.on('data', (c) => (raw += c));
        res.on('end', () => {
          let data = {};
          try {
            data = JSON.parse(raw);
          } catch {
            /* not JSON */
          }
          resolve({ status: res.statusCode, data });
        });
      }
    );
    req.on('timeout', () => req.destroy(new Error('ETIMEDOUT')));
    req.on('error', reject);
    req.end(payload);
  });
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
      const why = firstError || err;
      // The provider's DNS can't find us (common on rain): go around it.
      if (DNS_ERROR.test(errText(why)) || DNS_ERROR.test(errText(err))) {
        const ip = await resolveAround(new URL(url).hostname);
        if (ip) {
          try {
            return await postViaIp(url, ip, JSON.stringify(body), timeoutMs);
          } catch (err2) {
            throw new Error(explain(err2));
          }
        }
      }
      throw new Error(explain(why));
    }
  }
  const data = await res.json().catch(() => ({}));
  return { status: res.status, data };
}

module.exports = { postJson, explain, resolveAround, postViaIp, KNOWN_IPS };
