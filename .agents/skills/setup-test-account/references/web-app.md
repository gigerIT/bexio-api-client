# Entries in the Bexio web app

Settings are under the gear icon > `Alle Einstellungen`. Paths below start there
unless they name the main menu. Addresses are relative to
`https://office.bexio.com/index.php`.

| Entry | Path | Create |
| --- | --- | --- |
| VAT liable, effective, quarterly | Buchhaltung > Grundeinstellungen Mehrwertsteuer | `MWST-pflichtig` on, `Effektive Besteuerung`, `Jährliche Abrechnung` off. Locked once the year has bookings |
| Business year for next year | Buchhaltung > Geschäftsjahr ändern (`/accountingSettings/businessYearSettings`) | `Neues Geschäftsjahr`, keep the suggested dates. The API creates the calendar year only after this |
| VAT period | main menu Buchhaltung > Mehrwertsteuer (`/accountingReport/showTaxReport`) | `Abrechnungsperiode` = the oldest quarter of a past business year, `Quartal als abgerechnet markieren`, tick `Ich habe meine MWST-Abrechnung überprüft`, confirm. See below |
| Stock location | Stammdaten > Produkte: Lagerorte (`/artikel/stock_list`) | `Neuer Lagerort`: `API test location` |
| Stock area | Stammdaten > Produkte: Lagerplätze (`/artikel/stock_place_list`) | `Neuer Lagerplatz`: `Hauptgruppe` = the location, `API test area` |
| Contact sector | Stammdaten > Branchen (`/kontakt_branche/list`) | `Neue Branche`: `API test sector` |
| Bank account | main menu Banking (`/bank_account/list`) | `Bankkonto hinzufügen`: a valid example IBAN such as `CH93 0076 2011 6238 5295 7`, and every required owner field. Bexio derives the clearing number from the IBAN |

## Known limits

- `GET /3.0/accounting/vat_periods` returned nothing until a quarter was settled;
  opening the quarters did not help. Only Bexio support can reopen a settled quarter,
  so check first that it is empty (all 0.00). Never settle the current quarter: the
  tests book in it. Stop if the dialog asks for a booking, payment or submission.
- **Assumed for a brand-new company:** it has no past business year yet. Bexio says it
  creates one automatically from a booking in that year, so a manual entry dated in the
  previous year should add it. The first company set up from scratch has to confirm this.
- The trial has the package `Ultimate`. Its end date is under `Paket und Optionen`.
  Payroll, purchase orders and banking are enabled in it.
