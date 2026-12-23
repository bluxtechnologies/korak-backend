/**
 * Korak Digitals — Cloudflare Worker SMS Webhook Relay
 *
 * Why: Shared hosting WAFs (LiteSpeed / ModSecurity / Imunify360) sometimes
 * reset connections carrying `User-Agent: Go-http-client/1.1` from HeroSMS.
 *
 * Setup (Cloudflare Dashboard -> Workers & Pages -> Create -> Hello World -> Edit Code):
 *   1. Paste this entire file into worker.js and click Deploy.
 *   2. Optional (recommended): In Worker -> Settings -> Variables & Secrets:
 *      - TARGET_URL = "https://backend.korakdigital.com/api/v1/webhooks/sms"
 *      - RELAY_SECRET = "<same secret saved in Admin -> SMS Activations -> Settings>"
 *   3. Copy your `https://<worker-name>.<subdomain>.workers.dev` URL and paste it
 *      into HeroSMS Webhook Settings.
 */
export default {
  async fetch(request, env) {
    if (request.method === 'GET' || request.method === 'HEAD') {
      return new Response(
        JSON.stringify({ status: 'ok', relay: 'korak-sms-webhook-relay' }),
        { status: 200, headers: { 'Content-Type': 'application/json' } }
      );
    }

    if (request.method !== 'POST') {
      return new Response(
        JSON.stringify({ status: 'error', message: 'Method not allowed' }),
        { status: 405, headers: { 'Content-Type': 'application/json', Allow: 'POST, GET, HEAD' } }
      );
    }

    const targetUrl = env?.TARGET_URL || 'https://backend.korakdigital.com/api/v1/webhooks/sms';
    const rawBody = await request.text();
    const sourceIp = request.headers.get('CF-Connecting-IP') || '';

    const headers = {
      'Content-Type': request.headers.get('Content-Type') || 'application/json',
      'Accept': 'application/json',
      'User-Agent': 'Korak-Webhook-Relay/1.0',
    };

    if (sourceIp) {
      headers['X-Webhook-Source-Ip'] = sourceIp;
    }

    if (env?.RELAY_SECRET) {
      headers['X-Webhook-Relay-Secret'] = env.RELAY_SECRET;
    }

    const upstream = await fetch(targetUrl, {
      method: 'POST',
      headers,
      body: rawBody,
    });

    const responseText = await upstream.text();

    return new Response(responseText, {
      status: upstream.status,
      headers: {
        'Content-Type': upstream.headers.get('Content-Type') || 'application/json',
      },
    });
  },
};
