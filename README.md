# DLT SMS template checker (India)

Small, dependency-free scripts in **PHP, Node.js and Python** that catch the most common reasons an SMS is rejected by India's DLT platform, before you send it:

| Command | What it checks |
| --- | --- |
| `template` | Counts the `{#var#}` placeholders in a template and warns about look-alikes such as `{var}`, `{#VAR#}` or `{# var #}`, and about stray leading/trailing spaces |
| `match` | Tells you whether a final message still matches its approved template (each `{#var#}` may be replaced, the fixed wording must stay exactly the same) and prints the values that filled each variable |
| `parts` | Detects the encoding (GSM-7 or Unicode) and counts SMS parts: 160 / 153 characters per part for GSM-7, 70 / 67 for Unicode. Characters such as `[ ] { } ^ ~ \| € \` count as two in GSM-7 |
| `header` | Checks that a sender header is six letters or digits |

The scripts make no network calls and need no API key.

## Usage

```bash
# Python 3.8+
python3 python/dlt_check.py template "Your order {#var#} has shipped"
python3 python/dlt_check.py match "Your order {#var#} has shipped" "Your order 1042 has shipped"
python3 python/dlt_check.py parts "आपका OTP 482913 है"
python3 python/dlt_check.py header DVCONN

# Node.js 16+
node node/dlt_check.js match "Your order {#var#} has shipped" "Your order 1042 was shipped"
# NO MATCH - DLT will reject this message

# PHP 7.4+ (mbstring)
php php/dlt_check.php parts "Your OTP is 482913"
# encoding: GSM-7, length: 18, SMS parts: 1
```

Exit codes: `0` = ok, `1` = a problem was found, `2` = bad input. That makes the scripts easy to drop into a CI step or a pre-send hook.

The Node.js file also exports `checkTemplate`, `matches`, `smsParts` and `checkHeader`, and the Python and PHP files can be imported for the same functions.

## Why this matters

Every commercial SMS in India must be sent from a DLT-registered business, through an approved six-character sender header, using an approved content template. If the message you send does not match the approved template, the DLT platform rejects it. A changed word, an extra space or a misspelt `{#var#}` is enough.

A step-by-step guide to DLT registration is on DEV: see the article linked from this repository's website field.

## Sending the SMS

These scripts only check messages. To send transactional SMS (order, payment and dispatch alerts) or promotional SMS on your own DLT header and templates, see DV Connect: https://dvconnect.in/transactional-sms.php

For login OTPs on pre-approved templates without your own DLT registration, see our OTP SMS API examples: https://github.com/dvgroup-code/otp-sms-api-examples

## Support

- Email: support@dvhosting.in
- Phone / WhatsApp: +91-11-6965-3983

## License

MIT, see [LICENSE](LICENSE).
