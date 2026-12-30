#!/usr/bin/env python3
"""
DLT SMS template checker (India).

Checks, before you send:
  * that a message still matches its approved DLT template, where each
    {#var#} placeholder may be replaced by a value and the fixed wording
    must stay exactly as approved;
  * how many {#var#} placeholders a template has, and common typos
    such as {var}, {#VAR#} or {# var #};
  * the encoding (GSM-7 or Unicode) and how many SMS parts a message uses;
  * that a sender header is six characters long.

No packages needed. Python 3.8+.

Usage:
  python3 dlt_check.py template "Your order {#var#} has shipped"
  python3 dlt_check.py match "Your order {#var#} has shipped" "Your order 1042 has shipped"
  python3 dlt_check.py parts "Your OTP is 482913"
  python3 dlt_check.py header DVCONN

MIT License - DV Group (https://dvconnect.in)
"""

import re
import sys

PLACEHOLDER = "{#var#}"
# Anything that looks like a placeholder but is not exactly {#var#}
SUSPECT = re.compile(r"\{\s*#?\s*var\s*#?\s*\}", re.IGNORECASE)

# GSM 03.38 basic character set and extension table (extension chars cost 2)
GSM_BASIC = set(
    "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
    "¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà"
)
GSM_EXT = set("^{}\\[~]|€\f")

MAX_INPUT = 5000  # characters; refuse anything longer


def _check_len(text):
    if not isinstance(text, str):
        raise ValueError("text must be a string")
    if len(text) > MAX_INPUT:
        raise ValueError("text is longer than %d characters" % MAX_INPUT)


def check_template(template):
    """Return a dict with the placeholder count and any warnings."""
    _check_len(template)
    count = template.count(PLACEHOLDER)
    warnings = []
    for m in SUSPECT.finditer(template):
        if m.group(0) != PLACEHOLDER:
            warnings.append("'%s' is not a DLT placeholder; use %s" % (m.group(0), PLACEHOLDER))
    if count == 0:
        warnings.append("no %s placeholder: the message must match the template word for word" % PLACEHOLDER)
    if template != template.strip():
        warnings.append("leading or trailing spaces: they count as part of the approved wording")
    return {"placeholders": count, "warnings": warnings}


def matches(template, message):
    """True if message fits template, where each {#var#} matches 1+ characters."""
    _check_len(template)
    _check_len(message)
    parts = template.split(PLACEHOLDER)
    pattern = "^" + "(.+?)".join(re.escape(p) for p in parts) + "$"
    m = re.match(pattern, message, re.DOTALL)
    if not m:
        return False, []
    return True, list(m.groups())


def sms_parts(message):
    """Return (encoding, length_in_units, parts)."""
    _check_len(message)
    if all(ch in GSM_BASIC or ch in GSM_EXT for ch in message):
        units = sum(2 if ch in GSM_EXT else 1 for ch in message)
        single, multi, enc = 160, 153, "GSM-7"
    else:
        # Unicode (UCS-2): characters outside the BMP take two units
        units = sum(2 if ord(ch) > 0xFFFF else 1 for ch in message)
        single, multi, enc = 70, 67, "Unicode"
    if units == 0:
        return enc, 0, 0
    parts = 1 if units <= single else -(-units // multi)
    return enc, units, parts


def check_header(header):
    """Sender headers on DLT are six characters long."""
    _check_len(header)
    problems = []
    if len(header) != 6:
        problems.append("header must be 6 characters, got %d" % len(header))
    if not header.isalnum() or not header.isascii():
        problems.append("use letters or digits only")
    return problems


def main(argv):
    if len(argv) < 3:
        print(__doc__)
        return 2
    cmd = argv[1]
    try:
        if cmd == "template":
            r = check_template(argv[2])
            print("placeholders:", r["placeholders"])
            for w in r["warnings"]:
                print("warning:", w)
            return 1 if r["warnings"] else 0
        if cmd == "match" and len(argv) >= 4:
            ok, values = matches(argv[2], argv[3])
            print("match" if ok else "NO MATCH - DLT will reject this message")
            for i, v in enumerate(values, 1):
                print("  var %d: %r" % (i, v))
            return 0 if ok else 1
        if cmd == "parts":
            enc, units, parts = sms_parts(argv[2])
            print("encoding: %s, length: %d, SMS parts: %d" % (enc, units, parts))
            return 0
        if cmd == "header":
            problems = check_header(argv[2])
            print("ok" if not problems else "\n".join(problems))
            return 1 if problems else 0
    except ValueError as e:
        print("error:", e)
        return 2
    print(__doc__)
    return 2


if __name__ == "__main__":
    sys.exit(main(sys.argv))
