# Prices for Paymenter

What each way of paying costs, passed on or given back. And many prices changed at once, with one press to take it back. By Bloxent, part of Zrzur.

<!-- cover -->
![Prices for Paymenter: each way to pay, and every price at once](art/cover.png)
<!-- /cover -->

- **Fees and discounts for each way to pay:** percent, a fixed sum, at least, at most, for one money or all. Credit in the account can be cheaper too.
- **Seen before paying.** The list of ways to pay says what each one adds or takes off, and the sum of the bill changes in the moment somebody chooses. If a fee was changed in between, the new sum is shown first and nothing is paid yet.
- **Always one line on the bill**, never two, and never on a bill that is being paid. If somebody pays in another way that was still open, the bill follows the money that came.
- **Renewals from a saved card** get it as well. If the credit in the account is enough, they do not.
- **People in Europe are spared**, because the law there forbids such fees for private people and the usual cards. Discounts are for everybody.
- **Many prices at once:** by percent, by a sum or to one price, for categories, products, a word in the name, a time or a money, ending like .99 if you want. For new orders, for running services, or both.
- **Look first.** You see every price as it is and as it would be. A price that somebody else changed meanwhile stays.
- **One press takes it back.** What was changed by hand since then stays, and you are told how many.
- **What is left:** what each way of paying really kept, in percent, beside what your fees brought in.
- Seven languages, and it looks like your theme. With Bloxent Roost it takes every design.

<!-- pictures -->
## In pictures

### What it costs, before paying

Beside each way to pay stands what it adds or takes off, and the sum changes at once.

![Choosing how to pay a bill](art/page.webp)

### Ways to pay

A fee or a discount for each of them, also for credit in the account.

![The list of fees and discounts](art/fees.webp)

### Many prices at once

First every price as it is and as it would be. Then one press, and one to take it back.

![The page Many prices at once with its list](art/many.webp)

### What is left

What each way of paying really kept.

![The page What is left](art/costs.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install prices` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentPrices`.
2. Turn on **Prices**.
3. Under *Prices, Ways to pay* add a fee or a discount. Without one, every way to pay costs the same.

Tried with Paymenter 1.6.3.

## Good to know

- This is a tool, not advice. Whether you may charge for a way of paying depends on your country, theirs, and your contract with the company that takes the payment. Some forbid it everywhere, but allow a discount for other ways.
- “Europe” here is the EU, Iceland, Liechtenstein, Norway and the United Kingdom, by the country in the account. People whose country is not known are spared too.
- A fee is a normal line on the bill, with the tax of the shop as on every other line.
- Fees are not on bills somebody pays from outside the page of the bill.
- Not every way of paying tells Paymenter what it keeps. Then *What is left* says so and guesses nothing.
- If prices of running services rise, most contracts want people to be told before. The list shows how much it is together; the message you write yourself, for example with [Letters](https://github.com/bloxent/paymenter-letters).
- A price planned for a certain day, prices for groups and sales are in [Offers](https://github.com/bloxent/paymenter-offers).

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
