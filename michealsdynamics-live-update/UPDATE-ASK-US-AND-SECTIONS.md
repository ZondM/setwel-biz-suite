# Update: "Ask us" AI assistant, two surgical sections, company statement, photos, prices

## What's new
1. **Transpharm on photos:** product codes (Transpharm numbers) are removed from product pages and quote/invoice PDFs. The logos printed *inside* the photos are **not** removed (see "Photos" below).
2. **Softer photos:** all product photos are shown slightly less bright and less contrasty.
3. **Company statement:** on the home page, the new **About** page (`/about/`) and in every footer: *Micheals Dynamics Results (Pty) Ltd is a licensed medical device distributor (Class A and Class B), importer (India and China) and exporter (SADC: Botswana, Lesotho, Namibia, Mozambique), based in Khayelitsha, Cape Town.* "We supply" now starts with hospitals and doctors.
4. **Two sections everywhere** (home page, top menu, mobile menu, footer, shop pages):
   - **Surgical Consumables** (2,158 products): wound care, bandaging, cotton & gauze, IV/needles/syringes, urology & catheters, ostomy, respiratory, gloves, PPE, cleaning & waste, general surgical, POP & splints, renal, orthopaedic, aesthetics.
   - **Surgical Instruments & Equipment** (342 products): surgical instruments, blades, dental, patient monitoring & ECG, equipment & accessories, physiotherapy, furniture & trolleys, ENT.
5. **"Ask us" button** on every page (above WhatsApp). The AI assistant:
   - answers questions about products, prices, stock, delivery and payment, using **only your shop's live data** (it doesn't make up prices)
   - fills in the client's order list, collects their details, asks for consent, and creates the **same official PDF quote** as the cart page. The client gets **Download PDF / Pay now / Pay by EFT** buttons, the quote is emailed, and the invoice is emailed automatically after payment (exactly like now)
   - hands over to a person when the client asks, or when it can't answer: **you get an email with the whole conversation**, and the client gets a WhatsApp button
   - gives no medical advice
   - **Admin → Ask us chats:** every conversation, which ones need a person, and the quotes they made. Click **Mark as handled** when done.
6. **I-BONDING LCN 5ML: R770.39.** The shop and the quote already show R770.39. Google showed **R558.25**, an old price stored inside the product pages on your server. The new **Admin → Dashboard → "Update product pages for Google"** button corrects all 2,500 pages. From now on, any price you change in Admin updates its page automatically.

## Install (about 15 minutes)
1. cPanel → File Manager → **michealsdynamics.co.za** → Upload `michealsdynamics-site-update.zip` → right-click → **Extract** (replace files) → delete the zip. It has many small files (the AI toolkit); extracting can take a minute.
2. **PHP version:** cPanel → **MultiPHP Manager** (or "Select PHP Version") → michealsdynamics.co.za must be **PHP 8.1 or newer** (8.2 or 8.3 is fine). The rest of the site works on older PHP; only "Ask us" needs 8.1+.
3. **Switch on the AI:**
   - Go to **console.anthropic.com** → sign up or log in → **Billing**: add credit (e.g. $20) → **API keys** → **Create key** → copy it.
   - cPanel → File Manager → your **home folder** → right-click `md-payfast-config.php` → **Edit**. Add these two lines above `'site_url'`:
     ```
     'anthropic_api_key' => 'paste-your-key-here',
     'ai_daily_limit'    => 400,
     ```
     Save. (`md-payfast-config.php` in this folder shows where they go.)
   - Never send the key by email, WhatsApp or chat, and don't put it inside michealsdynamics.co.za.
4. Log in to **Admin** → Dashboard:
   - Click **Update product pages for Google** until it says *all done* (20 seconds per click).
   - Check that the Setup list shows ✅ for **"Ask us" AI assistant switched on**.
5. **Settings → delivery fees** (Cape Town and nationwide). Your I-BONDING quote said delivery "to be confirmed" because these are empty. With them set, quotes are complete and clients can pay immediately.
6. **Google:** search.google.com/search-console → **URL inspection** → paste `https://michealsdynamics.co.za/product/i-bonding-lcn-5ml-40315ea/` → **Request indexing**. Google updates the price within days. Other pages update on their own.
7. Test: open the site on your phone → **Ask us** → "I need 2 boxes of large nitrile gloves, please quote" → follow it to the end. Also try **Talk to a person** and check your email.

## Cost of the AI
- You pay Anthropic per use (not Micheals Dynamics' hosting). Model: **Claude Opus 5.5** (the most capable for this job).
- Rough guide: a simple question costs **under R1**; a full conversation that ends in a quote, about **R5 to R10**. Check real usage in console.anthropic.com → Usage.
- `ai_daily_limit` (400 messages a day) caps your bill. After the limit, clients are sent to WhatsApp.
- Cheaper option: add `'ai_model' => 'claude-haiku-5-5',` to the config. About 40 times cheaper, but less capable with long, complicated requests. Your choice; I'd start with the default.

## Privacy (POPIA)
Chats are stored privately in **md-data/chats** in your home folder. What clients type in "Ask us" (including name, phone, email if they give them) is sent to Anthropic to produce the replies. Add a line to your Privacy Policy, for example: *"Our website assistant is powered by Anthropic's Claude AI. Messages you type in Ask us are processed by Anthropic to answer you."*

## Photos (Transpharm logos)
The product photos come from Transpharm's website (they are loaded from transpharm.co.za), and they belong to Transpharm or the manufacturer. Editing their logo out of their photos isn't safe: removing a copyright mark from someone else's photos can break copyright law, and a supplier can ask you to remove them. What I did instead: no Transpharm codes anywhere on your site or documents. To get rid of the logos properly:
- ask Transpharm (or the manufacturers) for **unbranded product photos** you may use, or
- take your own photos and upload them in **Admin → Products → (product) → Photo**. Start with your best sellers.

## Notes
- Your top menu, footer and product pages already on the server update automatically (no need to re-upload the `product` folder).
- Keep sending me your current `data` folder before any future update, so your Admin changes are never overwritten. This update replaces `data/catalogue.js` (the section list). If you changed any **featured** products in Admin since the last update, tell me before you upload.
