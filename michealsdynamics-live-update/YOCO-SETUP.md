# Switching online payments to Yoco

PayFast is replaced by Yoco. Customers pay quotes by card, and the invoice is emailed to them automatically.

## 1. Upload the update (cPanel → File Manager)
1. Open the website folder **michealsdynamics.co.za**.
2. Upload **yoco-update.zip** there.
3. Right-click it → **Extract**. Say **yes** to overwrite.
4. Delete the zip.

(Or use the full michealsdynamics-site-update.zip instead. It holds the same changes plus everything else.)

## 2. Get the Yoco key (Yoco App, logged in as the business)
1. Open the **Checkout API** integration: app.yoco.com/manage/yoco-connect/integration?name=checkout_api
2. Tap **How to connect**. Under **Verified Domains**, tap **Add domain**, enter **michealsdynamics.co.za** and follow the steps. Live keys stay locked until this is done.
3. Copy the **Secret key**. It starts with `sk_live_`. Don't use the public key (`pk_…`).
   - Not ready for real money yet? Use the **test** secret key (`sk_test_`) first.

## 3. Put the key in the private settings file
1. In cPanel File Manager, go to your **HOME** folder (the one above michealsdynamics.co.za).
2. Open **md-payfast-config.php** → right-click → **Edit**.
3. Add this line directly under `return [`:

       'yoco_secret_key' => 'sk_live_PASTE_YOUR_KEY_HERE',

   Keep the quote marks and the comma at the end.
4. Save.
5. Leave the PayFast lines as they are. Once a Yoco key is set, they're ignored.

Never send the key to anyone (by WhatsApp, email or chat). It only goes in this file.

## 4. Connect
1. Go to michealsdynamics.co.za/admin → **Dashboard**.
2. In **Online payments (Yoco)**, click **Connect Yoco** once. It should show "✅ Connected" and the mode (TEST or LIVE).
3. If you change the key later (for example from test to live), click **Reconnect Yoco** again.

## 5. Test
1. Make a small quote on the website.
2. Open it and click **Pay**. You should land on the Yoco payment page.
   - With a **test** key, use the card shown on **Test card details** in the Yoco App (Checkout API → How to connect). The quote is marked PAID (a test invoice is emailed). Cancel that test quote in Admin afterwards.
   - With a **live** key, a real card is charged. You can refund it in the Yoco App.
3. Admin owner payment links (/pay/link.php) also go through Yoco now.

Note: Yoco's smallest payment is R2.
