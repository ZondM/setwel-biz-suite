# Admin panel + automatic quotes, payments and invoices

## What's new
- **Admin panel** at `https://michealsdynamics.co.za/admin/` (username + password)
  - **Products:** search, change name / price / stock / description, **upload photos** (resized automatically), add new products, remove products
  - **Quotes & invoices:** every quote, its status, PDFs; set a delivery fee; mark EFT payments as paid (sends the invoice)
  - **Settings:** phone and WhatsApp numbers, email, hours, **delivery fees**, bank details, quote validity
  - **Password:** change your username and password
- **Order Assistant** on the cart page: asks the client for their details step by step, then creates an official **PDF quote** and emails it
- The client **pays online** (PayFast) from the quote, or by EFT
- Once paid, the **invoice PDF is emailed automatically** to the client, and you get a "PAID - please dispatch" email
- Numbers: main + WhatsApp **074 742 3962**, alternative **071 076 2953**
- **Medical & surgical only:** all General Merchandise (baby, beauty, toiletries, foods, general range: 6,353 products) is removed. The shop now has **2,500 medical and surgical products**. Old General Merchandise links go to the Surgical section, old General Merchandise product pages say "no longer available", and they're removed from customers' carts.

## Install (10 minutes)
1. cPanel → File Manager → open **michealsdynamics.co.za** → **Upload** `michealsdynamics-site-update.zip` → right-click → **Extract** (replace existing files) → delete the zip.
2. In your **home folder** (not inside michealsdynamics.co.za), right-click **md-payfast-config.php** → **Edit**, and add this line above `'admin_password'`:
   `'admin_username' => 'admin',`
   Make sure `admin_password` is at least 10 characters. Save.
3. Open `https://michealsdynamics.co.za/admin/`, log in, then go to **Password** and set your own.
4. Go to **Settings** and fill in:
   - **Delivery fees** (Cape Town and nationwide). Without them, every quote waits for you to type the delivery fee in Admin before the client can pay.
   - **Bank details** (for the EFT option).
5. **Dashboard → "Finish removing General Merchandise" → Remove old pages now.** Click it until it says "All done". This moves the old General Merchandise product pages off the website into md-data. Nothing is deleted.
6. Test: add a product to the cart → **Get my instant quote** → complete the assistant → pay R5+ with your card → check that the invoice email arrives. Then refund it in PayFast.

## Day to day
- New quote: you get an email with the PDF. Nothing to do unless it says **"delivery to confirm"**. Then open it in Admin → Quotes, type the fee, and the client is emailed a payment link.
- Paid by PayFast: you get **"PAID ... please dispatch"** with the invoice. The client already has their invoice.
- Paid by EFT: when the money is in the bank, open the quote in Admin → **Mark as paid** (the invoice is emailed).

## Important
- Private data (quotes, invoices, admin login, automatic backups of every changed file) is kept in **md-data** in your home folder. Don't delete it.
- Changes made in Admin are saved in the website's data files. **Before I send any future website update, send me your current `data` folder**, so your admin changes are not overwritten.
