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

No step asked to accept terms or for subscription billing details. Stop if one does.

## Entries

| Entry | Path | Create |
| --- | --- | --- |
| VAT liable, effective, quarterly | Buchhaltung > Grundeinstellungen Mehrwertsteuer | `MWST-pflichtig` on, `Effektive Besteuerung`, `Jährliche Abrechnung` off. The setup wizard suggests exactly this. Locked once the year has bookings |
| Stock location | Stammdaten > Produkte: Lagerorte (`/artikel/stock_list`) | `Neuer Lagerort`: `API test location` |
| Stock area | Stammdaten > Produkte: Lagerplätze (`/artikel/stock_place_list`) | `Neuer Lagerplatz`: `Hauptgruppe` = the location, `API test area` |
| Contact sector | Stammdaten > Branchen (`/kontakt_branche/list`) | `Neue Branche`: `API test sector` |
| Bank account | main menu Banking (`/bank_account/list`) | Open `Muster Bank` > `Kontodaten vervollständigen`. Enter the test IBAN `CH22 0900 0000 8577 2176 5` in `IBAN`. Bexio fills in the clearing number. Check the owner fields, including postcode and house number, and save. Reload the list and verify that `Kontodaten vervollständigen` is gone |
| Accounting wizard | main menu Buchhaltung > `Buchhaltung einrichten` | See below. It replaces the business years and loads the chart of accounts, so do it before the next two entries |
| Business year for next year | Buchhaltung > Geschäftsjahr ändern (`/accountingSettings/businessYearSettings`) | `Neues Geschäftsjahr`, keep the suggested dates. Do this after the accounting wizard, which deletes the year again. The API creates the calendar year only after this |
| VAT period | main menu Buchhaltung > Mehrwertsteuer (`/accountingReport/showTaxReport`) | `Abrechnungsperiode` = the first quarter of the previous year, `Quartal als abgerechnet markieren`, tick `Ich habe meine MWST-Abrechnung überprüft`, confirm. See below |

## Accounting wizard

1. Payment accounts: `Weiter` stays blocked until the bank account is complete.
2. VAT rates: keep them.
3. Chart of accounts: template `AG/GmbH (kleine Firma)`, `Kontenplan laden`, keep the
   suggested VAT rates, then `Speichern und weiterfahren`. Before this, the company has no
   open revenue account with a default tax.
4. Start date: set `Start` to January of the **previous** year. This gives the past business
   year for the VAT period, without a manual entry.
5. Open items: none.
6. Opening balance: leave it empty.
7. Income statement: leave it empty.
8. Finish: tick `Geschäftsjahr … abschliessen` and confirm. This closes the empty year
   before the start year. Without it, Bexio does not let you settle a VAT quarter. If it was
   missed, go to Buchhaltung > `Geschäftsjahr abschliessen` > `Erfassung abschliessen`.

Then the business years are: two years ago (closed), the previous and the current year (open).

## Known limits

- `GET /3.0/accounting/vat_periods` returned nothing until a quarter was settled;
  opening the quarters did not help. Only Bexio support can reopen a settled quarter,
  so check first that it is empty (all 0.00). Never settle the current quarter: the
  tests book in it. Stop if the dialog asks for a booking, payment or submission.
- The trial has the package `Ultimate`. Its end date is under `Paket und Optionen`.
  Payroll, purchase orders and banking are enabled in it.
