# Company portal walk, 25 December 2026

What was walked, what was found, and what is still open. Everything was run against disposable copies of the development database; the real development database was not touched.

## Walked

| Area | How | Result |
| --- | --- | --- |
| Marketing (30 pages), Support (17 pages), as their own roles | Every page at 1440, 768 and 390 px; popups at 1440 | Clean |
| CEO: 77 pages (CRM, Customers, Finance, People, Support, Admin, Reports) | 1440, 768, 390 px; popups at 1440 and 390 | Clean |
| New deal, address popup, demo booking | Real clicks in the browser | Worked |
| Lead to demo to trial to quotation to payment to customer | Through the real controllers | Worked |
| After the sale: owner link, set password, single use of the link | Through the real controllers | Worked |
| Account: contact log, follow-ups, health, clinics, branches, go-live | Through the real controllers | Worked |
| Contract: add-on, entitlements, value, plan change, renew, renewal bill, part and full payment, cancel | Through the real controllers | Worked; renewal bill replaces the earlier open one |
| Documents: quotation, tax invoice, receipt, invoice PDF; credit note, refund, void | Fetched as PDFs | Worked; a paid-out clinic's payment cannot be voided, by design |
| Marketing: contact, audience, WhatsApp number, template, campaign; Support: SLA, ticket, reply, library | Outbound calls faked | Worked |
| People: hire, pay, announcement, opening, payroll period | Through the real controllers | Worked; nobody approves their own payroll or expense |

## Fixed in this walk

1. A deal with no owner e-mail could be won on payment and then fail to become a customer. It is now held back with a clear message (`DealStageService::lacksOwnerEmail`).
2. A campaign using a template WhatsApp had not approved stayed on "preparing" for ever. Launch now refuses it with a reason, and a campaign the job refuses goes back to a draft.
3. Marking a demo "No-show" took effect with no confirmation; it now asks first.
4. The owner and trial set-up messages greeted every doctor "Hi Dr,". They now say "Hi Dr Harshil".
5. A credit note showed as a bare 0 and a refund as a bare minus figure in the contract's payments list; each row now says what it is.
6. Marketing and Support had empty tabs in the Settings hub; each role now has its own links there.
7. Customer 360 (the account page) now has WhatsApp, Call and Email buttons in its header, like a deal does; the subscription page has a "Renew or change plan" button that opens the account's Contract tab; each waiting setup card has "Resend link" (with a confirmation) and "Call"; "1 contracts" now reads "1 contract".

## Still open

- A brand new company starts with no leave types and no support response targets. Set both on day one (the leave page has "Add the usual ones").
- Decided by the owner: a customer simply stops at the limit of the plan they were given and asks for an add-on when they want more. A limit set below current use is therefore allowed with no warning or follow-up; the account page still shows "Needs a bigger plan".
- WhatsApp sending, Instagram and online payment links were not exercised: they need a real Meta account and a payment gateway.
- Server, domain, mail, S3 buckets and credentials, ClamAV and the first backup and restore test still have to be arranged before go-live.
- The working tree is shared with the Dental work, so nothing here is committed.
