# MOQO Flipbook voor Craft CMS (1.x, Craft 3)

Maakt flipbooks van PDF-assets via de centrale dienst (flipbook.moqo.be). Een flipbook is een eigen element:

- je kiest een PDF uit de assets, de dienst zet hem om;
- je kiest per flipbook de functies (navigatie, zoeken, zoom, volledig scherm, download) en eventueel een afwijkende huisstijl;
- elk flipbook heeft een eigen URL per site (standaard `flipbook/{slug}`);
- met het veldtype **Flipbook** zet je hetzelfde flipbook op meerdere plaatsen in entries;
- in Twig: `{{ flipbook.render() }}` (inline, zonder iframe) of `{{ flipbook.render({ mode: 'iframe' }) }}`.

De huisstijl en standaardfuncties van het account (de API-sleutel) beheer je onder **Flipbooks → Huisstijl**; ze gelden voor alle flipbooks van dat account.

## Installatie

| Craft | Plugin-versie |
|---|---|
| 4 en 5 | 2.x |
| 3.7+ | 1.x |

Composer kiest zelf de juiste versie voor je Craft-versie:

```bash
composer require moqo/craft-flipbook
php craft plugin/install flipbook
```

In `.env`:

```
FLIPBOOK_API_KEY=fb_...        # sleutel van deze klant op flipbook.moqo.be (php artisan flipbook:site "Klant")
```

Daarna in **Instellingen → Plugins → MOQO Flipbook**: API-sleutel `$FLIPBOOK_API_KEY`, URI-formaat en eventueel een eigen template. De URL van de dienst staat bewust niet in het CP (klanten zien hem niet); standaard `https://flipbook.moqo.be`, overschrijven kan met `FLIPBOOK_API_URL` in `.env`.

## Niet vindbaar voor zoekmachines en AI

Flipbooks zijn bewust niet vindbaar:

- de eigen URL van een flipbook stuurt altijd `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex` mee (ook met een eigen template, dus ook als een SEO-plugin `index` zou zetten);
- flipbooks zijn geen entries en komen dus niet in de sitemap; de plugin zet ook niets in robots.txt (dat zou de URL's juist verraden);
- crawlers van AI-bedrijven (GPTBot, ClaudeBot, PerplexityBot, CCBot, ...) krijgen een 403, zowel op de site als op flipbook.moqo.be (pagina's, afbeeldingen en tekst);
- de pagina-afbeeldingen en tekst komen van flipbook.moqo.be, dat overal `noindex, noimageindex` meestuurt. Een ingesloten flipbook in een entry maakt de entry zelf dus niet rijker voor Google.

Een link blijft wel deelbaar: wie hem krijgt, kan het flipbook openen.

## Downloads, statistieken en analytics

- **Downloaden** zet je aan per account (Huisstijl) of per flipbook (Downloadknop voor de PDF). De knop in de viewer en `{{ book.downloadUrl }}` gaan via de eigen site (`/flipbook-download/<id>`): de PDF komt uit de asset, de dienst-URL blijft verborgen en de download wordt geteld. Staat downloaden uit, dan geeft die URL een 404.
- **Statistieken** in het overzicht van de flipbooks (kolommen Weergaven, Unieke bezoekers, Interacties, Downloads, sorteerbaar) en op het flipbookscherm. Ze worden om de 5 minuten bij de dienst opgehaald.
  - Weergave: het flipbook is geladen (zelfde bezoeker telt pas na 30 minuten opnieuw).
  - Unieke bezoekers: per dag op basis van IP-adres + browser. Het IP-adres wordt niet bewaard, enkel een hash met een dagelijks wisselende sleutel. Er worden geen cookies geplaatst. Of het tellen wacht op toestemming van de bezoeker stel je in onder Privacy (zie hieronder).
  - Interactie: de bezoeker deed iets (bladeren, zoeken, zoomen, overzicht, volledig scherm, download).
  - Bots en AI-crawlers tellen niet mee.
- **Analytics van de site**: de viewer stuurt events naar Google Tag Manager (`dataLayer`), GA4 (`gtag`), Matomo, Plausible of Fathom, wat er op de pagina staat. Ook bij de iframe-modus (de plugin geeft ze door aan de pagina).

| Event | Wanneer | Parameters |
|---|---|---|
| `flipbook_view` | flipbook geladen | `flipbook_id`, `flipbook_title`, `page` |
| `flipbook_page` | andere pagina | + `page` |
| `flipbook_interaction` | zoeken, zoomen, overzicht, volledig scherm, download | + `interaction_type` |
| `flipbook_download` | klik op downloaden | + `file_name` |
| `flipbook_search` | zoekterm in het document | + `search_term` |
| `flipbook_click` | klik op een link, paginasprong of video in het flipbook | + `click_type` (link, page, video), `link_url` |

In GTM: maak een trigger "Aangepaste gebeurtenis" met naam `flipbook_download` (of regex `flipbook_.*`) en een GA4-event-tag die de parameters doorgeeft. Het element stuurt ook een DOM-event `flipbook:track` uit, voor eigen scripts.

## Interactief: links en video's

- **Links uit de PDF** (naar websites, e-mail, telefoon of een andere pagina) zijn automatisch klikbaar in de viewer. Uitzetten kan per flipbook of voor het hele account (Links uit de PDF klikbaar).
- **Zones tekenen**: op het flipbookscherm, bij Interactief, klik je op "zones bewerken". Sleep op een pagina om een zone te tekenen en kies:
  - **Link**: website, e-mailadres of telefoonnummer (eventueel in een nieuw tabblad);
  - **Naar pagina**: springt naar een andere pagina;
  - **Video**: YouTube, Vimeo of een MP4-link, af te spelen op de pagina zelf of in een pop-up.
  Zones verplaats en vergroot je met de muis (of de pijltjestoetsen), Delete verwijdert ze. Ze blijven bewaard bij een nieuwe PDF en na terugzetten uit de prullenbak.
- Klikken op links, paginasprongen en video's tellen mee in de Analytics en gaan als `flipbook_click` naar de analytics van de site.

## Wachtwoord

Per flipbook kan je onder Beveiliging een wachtwoord instellen. Bezoekers zien dan eerst een wachtwoordscherm in de huisstijl van het flipbook; pagina's, tekst en download komen pas na het juiste wachtwoord (de toegang blijft 12 uur geldig in dat tabblad). De pagina-afbeeldingen staan dan niet meer publiek op de dienst. Een nieuw wachtwoord sluit wie het oude kende meteen uit. Downloaden via `/flipbook-download/<id>` kan niet bij een beveiligd flipbook, enkel via de knop in de viewer na het ingeven van het wachtwoord. Het wachtwoord wordt versleuteld bewaard in de database.

## Analytics-pagina

Onder **Flipbooks → Analytics** staat een rapport per periode (maand, jaar, laatste 30 dagen of zelf gekozen) voor alle flipbooks of één:

- weergaven, unieke bezoekers, downloads, downloadratio, gemiddelde leestijd, pagina's per bezoek, interacties en landen, telkens met het verschil tegenover de vorige periode;
- verloop per dag (tot 62 dagen) of per maand;
- landen (uit een lokale database op de dienst, het IP-adres wordt niet bewaard), toestellen en browsers;
- verwijzers (waar bezoekers vandaan kwamen) en de pagina's van de site waarop het flipbook bekeken werd;
- bereik per pagina (waar lezers afhaken) en zoektermen, voor één flipbook;
- wanneer er gelezen wordt (weekdag × uur);
- tabel per flipbook en een CSV-export.

Leestijd telt alleen als het flipbook zichtbaar is en de bezoeker de laatste 2 minuten actief was. Een bezoek is één keer laden van de pagina (geen cookie).

## Privacy

Onder **Flipbooks → Privacy** stel je in:

- **Wachten op toestemming van de bezoeker** (standaard aan): flipbooks tellen pas een bezoek wanneer de bezoeker statistiekcookies aanvaardt in de cookiebanner van de site. Herkend worden Cookiebot, CookieYes, OneTrust, Complianz en Google Consent Mode (`analytics_storage`). Een eigen banner geeft toestemming met `MoqoFlipbook.setConsent(true)` of `document.dispatchEvent(new CustomEvent('flipbook:consent', { detail: { statistics: true } }))`. Zonder toestemming werkt het flipbook gewoon, maar worden weergaven, leestijd, kliks en downloads niet geteld. Werkt ook in de iframe-modus (de pagina beantwoordt de vraag van het iframe). Uit: altijd tellen, op basis van gerechtvaardigd belang.
- **Pagina met de privacyverklaring**: op die pagina zet de plugin automatisch een paragraaf over de flipbooks, op de plek van `<!-- flipbook-privacy -->` als die in de template of een tekstveld staat, anders onderaan in `<main>` (of voor `</body>`). In een template kan het ook met `{{ craft.flipbook.privacyText() }}`; dan wordt hij niet nog eens automatisch toegevoegd.
- **Tekst per site**: standaard een tekst in het Nederlands, Frans of Engels (volgens de taal van de site) die meevolgt met de keuze voor toestemming en de bewaartermijn van de dienst (25 maanden; oudere statistieken worden automatisch verwijderd). Je kan per site een eigen titel en tekst ingeven; `{retention}` wordt het aantal maanden.

De paragraaf heeft de klasse `flipbook-privacy` en het anker `#flipbooks`. Deze instellingen staan in de database (niet in de projectconfig), dus ze zijn ook op productie aan te passen.

## Gebruik in templates

```twig
{# Flipbook-veld in een entry #}
{% set book = entry.flipbook.one() %}
{% if book %}
  {{ book.render() }}                                {# inline webcomponent, hoogte volgt het boek #}
  {{ book.render({ mode: 'iframe' }) }}              {# iframe #}
  {{ book.render({ height: '80vh', page: 3 }) }}     {# vaste hoogte, startpagina #}
  <a href="{{ book.url }}">Open als aparte pagina</a>
  <a href="{{ book.downloadUrl }}">Download de PDF</a>
  <img src="{{ book.coverUrl }}" alt="">
{% endif %}

{# Alle klaar zijnde flipbooks #}
{% for book in craft.flipbook.flipbooks().remoteStatus('ready').all() %}
  <a href="{{ book.url }}">{{ book.title }}</a>
{% endfor %}
```

Opties van `render()`: `mode` (`inline` of `iframe`), `height`, `page`, `class`, `fit` en `deeplink` (inline).

Eigen pagina per flipbook: standaard een eenvoudige volledige pagina. Zet in de instellingen een eigen template (bv. `_flipbook/entry`); die krijgt de variabele `flipbook`.

## Status van de omzetting

Na het bewaren zet de dienst de PDF om. Het bewerkscherm ververst de status vanzelf; op de site haalt `render()` hem op zolang het boek nog bezig is. Wil je meteen een melding, stel dan op de dienst de webhook van de site in op `https://<site>/actions/flipbook/webhook` en zet hetzelfde secret in de plugin-instellingen.

## Rechten

- **Flipbooks beheren**: flipbooks aanmaken, bewerken en verwijderen.
- **Huisstijl aanpassen**: de huisstijl en standaardfuncties van het account.
- **Analytics bekijken**: de Analytics-pagina (ook zichtbaar met Flipbooks beheren).
- **Privacy-instellingen aanpassen**: de Privacy-pagina.

Verwijder je een flipbook (ook naar de prullenbak), dan verdwijnt het ook van de dienst; terugzetten laadt het opnieuw op.
