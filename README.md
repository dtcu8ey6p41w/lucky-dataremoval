# Lucky_DataRemoval: Gegevens verwijderen

Magento 2-module die de persoonsgegevens van één klant wist, terwijl het account, het klant-ID en alle orders blijven bestaan.

## Waarom

Een klant kan onder de AVG vragen om verwijdering van de eigen gegevens. De winkel moet orders en omzetgeschiedenis wel bewaren. Het standaard verwijderen van een klant in Magento past daar niet bij. Deze module anonimiseert daarom de klant en laat de orders gekoppeld aan het klant-ID.

## Bediening

- **Backend.** Op de pagina van een klant staat de knop "Account gegevens verwijderen". Na een bevestigingsvenster wordt de klant geanonimiseerd. Daarna toont de knop uitgeschakeld "Gegevens verwijderd op" met datum en tijd.
- **Rechten.** De knop vereist het recht "Gegevens verwijderen (Lucky)" (`Lucky_DataRemoval::anonymize`) onder klantbeheer.
- **Opdrachtregel.** Met een bevestigingsvraag, die met `--force` wordt overgeslagen:

```bash
bin/magento lucky:dataremoval:anonymize <klant-ID>
```

## Wat er gebeurt

Alles loopt in één databasetransactie. Bij een fout wordt niets gewijzigd.

| Onderdeel | Actie |
|---|---|
| Klantaccount | E-mail wordt `verwijderd-<ID>@example.com`, naam wordt "Verwijderde klant <ID>". Tussenvoegsel, aanhef, geboortedatum, geslacht, btw-nummer, wachtwoord, resettoken en standaardadressen worden leeggemaakt. |
| Klantadressen | Verwijderd. |
| Extra klantvelden | Alle eigen attribuutwaarden (`customer_entity_*`), klantnotities en API-tokens verwijderd. |
| Orders | E-mail vervangen door het plaatsvervangende adres. IP-adres gewist. |
| Orderadressen | Telefoon, fax en e-mail gewist. |
| Overzichten van orders, facturen, verzendingen en creditnota's | E-mail vervangen. |
| Winkelwagens | E-mail, naam en geboortedatum vervangen of gewist. Telefoon, fax en e-mail uit de adressen gewist. |
| Nieuwsbrief | Inschrijving verwijderd, op klant-ID of op het oude e-mailadres. |
| Logboek | Regel in `lucky_dataremoval_log` met klant-ID, tijdstip, uitvoerder en aantallen. Geen persoonsgegevens. |

Daarna wordt de klant in het klantenoverzicht opnieuw geïndexeerd.

## Gevolgen

- De klant kan niet meer inloggen, want het wachtwoord is gewist.
- De actie is onomkeerbaar.

## Wat bewust blijft staan

Naam en afleveradres in de orders zelf blijven bewaard. Uit orders worden alleen telefoonnummer, fax, e-mailadres en IP-adres gewist. Een order is daardoor nog tot een persoon te herleiden.

## Wat de module niet raakt

- Tabellen van andere modules.
- Recensies, verlanglijstjes en inloghistorie.
- Verzonden e-mails, logbestanden en back-ups.
- Gegevens bij externe partijen, zoals de betaalprovider en de boekhouding.

De module is dus een gerichte anonimisering en geen volledige AVG-verwijdering.

## Installatie

Plaats de bestanden in `app/code/Lucky/DataRemoval` en voer uit:

```bash
bin/magento module:enable Lucky_DataRemoval
bin/magento setup:upgrade
```

## Techniek

De logica staat in `Model/Anonymizer.php` en werkt met directe SQL. Elke tabel en kolom wordt eerst op bestaan gecontroleerd, zodat de module op elke Magento 2-installatie draait. Vereist PHP 8.1 of hoger.
