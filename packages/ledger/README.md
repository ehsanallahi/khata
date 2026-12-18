# ravistack/ledger

The accounting core of Khata (SRS §2 "Package boundary", §3).

It knows accounts, journal entries, journal lines, periods and money. It does
not know what an invoice, a bill or a bank statement is: the application
translates those into journal entries and hands them to this package.

Rules:

- No dependency on the application (`App\`) and no Eloquent models from it.
- Tests in `tests/` run without booting Laravel.
- Built in phase 2. Until then this package is intentionally empty.
