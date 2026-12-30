# Entries in the Bexio web app

Settings are under the gear icon > `Alle Einstellungen`. Paths below start there
unless they name the main menu. Addresses are relative to
`https://office.bexio.com/index.php`.

## New company

1. Company selector > `Neue Firma erstellen`. The form asks only for `Firmenname`. Click
   `Jetzt loslegen` once. If it fails, check the company list before trying again.
2. Bexio switches to the new company. The selector shows a generated name until the setup
   wizard is finished, so check the name in the wizard. Postpone the tour with `Später`.
3. `bexio-Konto einrichten` has four steps: company data (an invented address and phone
   number; Bexio copies the address to the bank account), logo (`Überspringen`), currency
   CHF, and VAT. Then the selector shows the company name.

No step asked to accept terms or for payment details. Stop if one does.

## Entries

| Entry | Path | Create | Needs IBAN |
| --- | --- | --- | --- |
| VAT liable, effective, quarterly | Buchhaltung > Grundeinstellungen Mehrwertsteuer | `MWST-pflichtig` on, `Effektive Besteuerung`, `Jährliche Abrechnung` off. The setup wizard suggests exactly this. Locked once the year has bookings | no |
| Business year for next year | Buchhaltung > Geschäftsjahr ändern (`/accountingSettings/businessYearSettings`) | `Neues Geschäftsjahr`, keep the suggested dates. The API creates the calendar year only after this | no |
| Stock location | Stammdaten > Produkte: Lagerorte (`/artikel/stock_list`) | `Neuer Lagerort`: `API test location` | no |
| Stock area | Stammdaten > Produkte: Lagerplätze (`/artikel/stock_place_list`) | `Neuer Lagerplatz`: `Hauptgruppe` = the location, `API test area` | no |
| Contact sector | Stammdaten > Branchen (`/kontakt_branche/list`) | `Neue Branche`: `API test sector` | no |
| Bank account | main menu Banking (`/bank_account/list`) | **The user does this, see step 1 of the skill.** A new company has the incomplete account `Muster Bank`, and `Bankkonto hinzufügen` is disabled until it is complete: `Kontodaten vervollständigen`, a valid example IBAN such as `CH93 0076 2011 6238 5295 7`. Check that every required owner field is filled. Bexio derives the clearing number from the IBAN | the user enters it |
| Accounting wizard | main menu Buchhaltung > `Buchhaltung einrichten` | Eight steps. Step 1 stays blocked until the bank account is complete. Bexio says that figures of the previous year can stay empty. **Steps 2 to 8 are unconfirmed** | yes |
| VAT period | main menu Buchhaltung > Mehrwertsteuer (`/accountingReport/showTaxReport`) | `Abrechnungsperiode` = the oldest quarter of a past business year, `Quartal als abgerechnet markieren`, tick `Ich habe meine MWST-Abrechnung überprüft`, confirm. See below | yes: the page opens only after the accounting wizard |

## Known limits

- `GET /3.0/accounting/vat_periods` returned nothing until a quarter was settled;
  opening the quarters did not help. Only Bexio support can reopen a settled quarter,
  so check first that it is empty (all 0.00). Never settle the current quarter: the
  tests book in it. Stop if the dialog asks for a booking, payment or submission.
- **Unconfirmed:** a brand-new company has only the current business year. Bexio says it
  creates one automatically from a booking in that year, so a manual entry dated in the
  previous year should add it. The next complete setup has to confirm this.
- The trial has the package `Ultimate`. Its end date is under `Paket und Optionen`.
  Payroll, purchase orders and banking are enabled in it.
