=== Wortic Agentic Commerce ===
Contributors: wortic
Tags: ai agents, agentic commerce, x402, stablecoin, crypto payments
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI shopping agents find your products and pay in USDC (x402). Every deal gets a receipt signed on WATP.

== Description ==

AI agents already shop for people. This plugin opens your online store to them, on your terms. It works on top of the WooCommerce plugin, which must be active.

* **Agents find your products.** Your catalog is published in the formats agents read: the UCP profile at `/.well-known/ucp`, UCP catalog search and lookup, and an ACP product feed. Only published, visible products with a price go out.
* **Agents pay in USDC.** An agent opens a checkout session, gets the total and pays with x402 (USDC on Base). The payment is checked and settled by an x402 facilitator before the order is marked paid. The money goes straight to your wallet. The plugin stores only your public address, never a private key.
* **Every deal has proof.** Each step (interest, proposal, payment or cancellation) is recorded on WATP, the Wortic Autonomous Trade Protocol, and comes back with an Ed25519 receipt. You can check every receipt from the order screen without trusting anyone.
* **People stay in charge.** Set a limit: orders above it wait for a person, who pays at the order page with your usual methods (Pix, card). Unpaid agent orders are cancelled after the time you choose.
* **A wallet panel.** See the USDC balance, add balance, transfer, pay a payment request and read the statement of what agents paid. Transfers and payments are approved in your own wallet.

Agent orders are normal store orders: stock, taxes, shipping zones, e-mails and reports work as usual. The plugin supports High-Performance Order Storage (HPOS).

= How an agent buys =

1. Reads `https://your-store/.well-known/ucp`.
2. Searches: `POST /wp-json/wortic/v1/ucp/catalog/search`.
3. Opens a session: `POST /wp-json/wortic/v1/ucp/checkout-sessions` with `line_items` (and `fulfillment.address` for items that ship).
4. Pays: `POST /wp-json/wortic/v1/ucp/checkout-sessions/{id}/complete`. Without payment the answer is HTTP 402 with the x402 terms in `PAYMENT-REQUIRED`. The agent signs the USDC transfer and sends it in `PAYMENT-SIGNATURE`.

= What you need =

* A Wortic account key (free plan: 1,000 recorded messages a month) to record deals on WATP. Create it at https://app.wortic.com/api-dados. Without a key, sales still work; they are just not recorded on WATP.
* A wallet address on Base that receives USDC.
* An x402 facilitator. The default (x402.org) serves only the Base Sepolia test network. For real money on Base, use a facilitator that serves Base mainnet.

== External services ==

This plugin connects to the services below. Nothing is sent before you configure and turn on the related option.

= WATP (Wortic) =
Records each agent deal and returns a signed receipt; reads your monthly usage; lists your store in the public WATP registry (only if you turn on "WATP registry"); reads the node public key to check receipts.
* When: when an agent opens, pays or cancels a checkout session (only with an account key saved), when you click "Check now" or "Check receipts", and twice a day for the registry listing (only if turned on).
* Data sent: your account key; the deal (product names, SKUs, quantities, prices, currency, order number, payment terms, transaction hash and payer address, the agent id and the agent's public URL); for the registry, your store name, store URL and node id. No customer e-mail or address is sent.
* Service: https://watp.wortic.com — Terms: https://wortic.com.br/termos — Privacy: https://wortic.com.br/politica-de-privacidade

= x402 facilitator (default: x402.org) =
Checks the agent's signed USDC payment and settles it on chain.
* When: only when an agent sends a payment for an order.
* Data sent: the signed payment from the agent (payer and receiver addresses, amount, signature) and the payment terms of the order.
* Default service: https://x402.org/facilitator — Terms and privacy: https://www.x402.org/ (run by Coinbase: https://www.coinbase.com/legal/user_agreement and https://www.coinbase.com/legal/privacy). You can change the facilitator in Settings.

= Base network public RPC =
Reads the USDC balance of your receiving address for the wallet panel.
* When: when you open the Overview or Wallet screens (cached for one minute) or click "Refresh".
* Data sent: your public wallet address.
* Service: https://mainnet.base.org and https://sepolia.base.org — Terms: https://docs.base.org/terms-of-service — Privacy: https://docs.base.org/privacy-policy

= Banco Central do Brasil (PTAX) =
Gets the official BRL to USD selling rate to price orders in USDC when the store currency is BRL.
* When: when an agent opens a checkout session (cached for 30 minutes).
* Data sent: only the date range of the query.
* Service: https://olinda.bcb.gov.br — Terms and privacy: https://www.bcb.gov.br/acessoinformacao/politicaprivacidade

== Installation ==

1. Make sure the WooCommerce plugin is installed and active.
2. Install this plugin from Plugins > Add New, or upload the zip, and activate it.
3. Open the Wortic menu > Settings. Paste your account key, your receiving wallet address and choose the network.
4. Tick "Open to agents" and save. Your profile is now at `/.well-known/ucp`.
5. Optional: tick "WATP registry" so agents that search WATP find your store.

== Frequently Asked Questions ==

= Does the plugin hold my money or keys? =
No. Agents pay straight to your public wallet address. Transfers and payments from the panel are approved in your own wallet in the browser.

= Which currencies can be priced in USDC? =
USD (1 to 1) and BRL (official PTAX rate of Banco Central do Brasil, frozen in the order when the session opens). For other store currencies, agents cannot pay in USDC and the plugin says so.

= Do I need a Wortic plan? =
The free plan records 1,000 messages a month. Each agent order uses two to four messages. Sales work without a key; they are just not recorded on WATP.

= Can a person pay an agent order? =
Yes. Every session has a `continue_url`: the order page where a person pays with the store's usual methods.

== Screenshots ==

1. Overview: wallet balance, paid agent orders, WATP usage and the four setup steps.
2. Wallet: balance, add balance, transfer, pay and the statement of agent payments.
3. Agents: where agents find the store, the WATP registry and the signed receipts.
4. Settings: account key, network, receiving wallet, facilitator and limits.

== Changelog ==

= 1.0.1 =
* Security: password-protected products are no longer returned by the agent catalog search, lookup and feed, and cannot be bought through agent checkout.
* Public agent routes now declare __return_true explicitly as their permission callback.

= 1.0.0 =
* First release: UCP profile, catalog and checkout for agents, ACP feed, x402 payments in USDC on Base, WATP receipts, wallet panel.

== Upgrade Notice ==

= 1.0.1 =
Hides password-protected products from AI agents. Recommended for every store.

= 1.0.0 =
First release.
