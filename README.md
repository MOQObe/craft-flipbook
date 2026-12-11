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

## Gebruik in templates

```twig
{# Flipbook-veld in een entry #}
{% set book = entry.flipbook.one() %}
{% if book %}
  {{ book.render() }}                                {# inline webcomponent, hoogte volgt het boek #}
  {{ book.render({ mode: 'iframe' }) }}              {# iframe #}
  {{ book.render({ height: '80vh', page: 3 }) }}     {# vaste hoogte, startpagina #}
  <a href="{{ book.url }}">Open als aparte pagina</a>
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

Een flipbook in de prullenbak blijft op de dienst bestaan; pas bij definitief verwijderen wordt het daar ook verwijderd.
