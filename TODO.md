# TODO – šablony pro restaurace (Rest-wordpress, Rest-drupal, Rest-next)

Kontrolní seznam všeho, co je hotové a co ještě chybí. Výchozí trh jsou USA.
Odškrtávat průběžně. Jména skutečných podniků sem nepatří (repozitáře jsou veřejné).

Legenda: **WP** = Rest-wordpress, **D** = Rest-drupal, **N** = Rest-next.

## 1. Funkce (pluginy a moduly, které jdou zapnout a vypnout)

### Hotovo
- [x] Designy: 4 přepínatelné designy se stejným HTML (20. 12.) – WordPress: Vzhled → Editor → Styly; Drupal: Vzhled → Nastavení → Design (recepty volí výchozí); Next: REST_THEME. Barvy jsou v Next themes.css, do WP a Drupalu je převádí tools/designs.py (kopie ve složce grepic-sablony/tools), kontrast WCAG AA hlídají testy.
- [x] Automatické SEO (20. 12.): titulky s typem obsahu, popisek a canonical, obrázek ke sdílení z titulku, X karty, drobečková navigace, /sitemap.xml se všemi jazyky, box „Search and sharing“ – rest_seo
- [x] Alt texty při uložení (název souboru, volitelně AI) a seznam Obsah → Alt text to check, videa bez titulků – rest_media
- [x] Rychlost: page cache, BigPipe, agregace CSS a JS, WebP ve všech stylech obrázků – rest_performance
- [ ] robots.txt: doplnit řádek Sitemap: https://domena/sitemap.xml při nasazení
- [x] Trh USA jako výchozí: USD, 9 hlavních US alergenů, 12hodinový čas, otevírací doba „Mon thru Thu 11am–10pm“; přepínač na EU a CZ – WP, D, N
- [x] Pryč Wolt, Foodora, Bolt Food; místo nich vlastní online objednávky (Toast, Square, ChowNow, Olo) jako první, pak DoorDash, Uber Eats, Grubhub a ezCater – WP, D, N
- [x] Rezervace vlastním formulářem nebo přes OpenTable, Resy, Tock, SevenRooms, Yelp; čekací listina, vyzvednutí u auta (curbside) – WP, D, N
- [x] Menu: brunch, lunch, dinner, happy hour, kids, dezerty, nápoje, catering, denní a sezónní, s časem podávání a PDF – WP, D, N
- [x] Jídla s cenou, porcí, kaloriemi, dietami (vegan, gluten free, dairy free, halal, kosher…), „Contains: milk, wheat“, upozornění na alergie, syrové jídlo a věta o 2 000 kaloriích – WP, D, N
- [x] Dárkové karty (eGift, fyzické, zůstatek) – WP, D, N
- [x] Catering: balíčky, pro kolik lidí, cena za osobu, minimum, předstih, objednávka nebo poptávka – WP, D, N
- [x] Soukromé akce a pronájem (private dining, minimum útraty) – WP, D, N
- [x] Recenze: odkazy na Google, Yelp, Tripadvisor, OpenTable jen na skutečné domény, citace hostů jen se souhlasem – WP, D, N
- [x] Věrnostní program (Toast, Square, Thanx, Punchh) – WP, D, N
- [x] Akce, práce (JobPosting), sváteční otevírací doba s bannerem, newsletter, GA4 se souhlasem, SEO se strukturovanými daty (Restaurant, Menu, OrderAction, kuchyně, cenová hladina) – WP, D, N
- [x] Angličtina a španělština, anglické adresy stránek, americké ukázkové podniky – N (WP a D obsah přes Polylang/WPML a Content Translation)
- [x] Profily a recepty: single restaurant, restaurant group, fast casual, bar and events, full – WP, D
- [x] Filtr menu pro hosty: „bez arašídů“, „jen vegan“; jídla bez údajů o alergenech se při filtru skryjí – WP, D, N
- [x] „Otevřeno teď · zavírá v 22:00“ podle otevírací doby a dnešních svátečních hodin – WP, D, N
- [x] Výživové hodnoty u jídla (sodík, tuky, sacharidy, cukry, bílkoviny) i ve strukturovaných datech – WP, D, N
- [x] Vložené rezervace a objednávky (widget OpenTable, Resy, Tock, SevenRooms, Toast, Square…) jen z jejich vlastních https domén, v sandboxu – WP, D, N
- [x] Tým a šéfkuchař (Person), časté dotazy hostů (parkování, oblečení, děti, psi, korkovné, alergie; FAQPage), média a ocenění (award ve strukturovaných datech) – WP, D, N

### Chybí
- [ ] Synchronizace menu z pokladny (Toast, Square, Clover API), aby se ceny neopisovaly ručně – WP, D, N
- [ ] Fotogalerie a Instagram bez sledovacích skriptů – WP, D, N
- [ ] Synchronizace otevírací doby s Google Business Profile – WP, D
- [ ] QR kód na menu ke stolům (tiskový stolní štítek s odkazem na menu) – WP, D, N
- [ ] Ukázková data jako jeden JSON pro WP, Drupal i Next (jako u měst) – WP, D, N
- [ ] Překlad rozhraní pluginů a modulů do španělštiny (.po, interface translation) – WP, D
- [ ] Anglické ukázkové podniky a menu i ve WP a Drupalu (seed příkaz), teď jen v N – WP, D
- [ ] Apartmány: kontrola textů pro US trh nebo vypnout ve výchozích profilech (v single restaurant už vypnuté) – WP, D

## 2. Testy a kvalita
- [x] Unit a integrační testy WP (PHPUnit s MySQL), phpcs – WP
- [x] Smoke test instalace z receptu (424 kontrol) – D
- [x] Vitest (86 testů), build a kontrola stránek v CI včetně „Contains: Milk“ a „Order online“ – N
- [ ] Automatický test přístupnosti (axe nebo Pa11y) a Lighthouse CI – N, WP, D
- [ ] Playwright: rezervace, objednávka, přepnutí jazyka, menu na mobilu – N, WP, D

## 3. Infrastruktura a provoz
- [ ] Repozitáře přepnout na soukromé (jen Marek v nastavení GitHubu)
- [ ] Hosting: Next na Vercelu nebo Node v Dockeru; WordPress na WP Engine, Kinsta nebo VPS; Drupal na Pantheonu nebo VPS
- [ ] Jedna instalace pro více restaurací (multisite nebo více webů z jednoho repozitáře) a postup na spuštění nového podniku do hodiny
- [ ] Prostředí staging a produkce, nasazení z GitHub Actions
- [ ] Domény restaurací, DNS, TLS, přesměrování starého webu (redirect mapa)
- [ ] CDN (Cloudflare) a optimalizace obrázků
- [ ] Zálohy denně mimo hosting a test obnovy
- [ ] Monitoring dostupnosti a chyb (Sentry), upozornění
- [ ] Odesílání rezervačních e-mailů (Postmark nebo SendGrid), SPF, DKIM, DMARC na doméně restaurace
- [x] Bezpečnostní aktualizace: Dependabot zapnutý 20. 12. na Markovo ano (balíčky týdně, nejvýš 5 PR; GitHub Actions měsíčně)
- [ ] Ochrana osobních údajů: zásady (CCPA pro Kalifornii), cookie lišta, doba uchování rezervací
- [ ] Google Business Profile, Search Console a sitemap u každého spuštěného webu
- [ ] Návod pro majitele restaurace: jak upravit menu, ceny, svátky a akce

## 4. Obchod
- [ ] Kontrolní seznam pro audit starého webu restaurace (SEO, mobil, menu jako text, objednávky, rezervace) pro telefonáty
- [ ] Ceník: spuštění, měsíční správa, hosting
- [ ] Demo web na vlastní doméně pro ukázky při volání

## Design (modern skin, Dec 2026)

The look is shared by WordPress, Drupal and Next.js: utility bar, header with
main task button, picture hero with search, "I want to…" tiles over the hero,
cards with pictures and date stamps, figures band and a full footer (classes
`k-*`). Each design changes colours, fonts, corner radius, hero layout and the
artwork. Layout patterns follow current award-winning sites (no copying):
West Palm Beach and Richland County (Granicus Website of the Year), Port St.
Lucie, Boston.gov brand, Carnegie Mellon (Webby 2026), the UW homepage case
study, Forage Kitchen and the Owner.com 2026 restaurant list.

- Fonts: bundled, SIL Open Font License (licence next to each file).
- Pictures: drawn in code, ours to ship. A post's own photo replaces the
  picture on its card.
- Regenerate: `tools/skin.py`, `tools/wpskin.py`, `tools/drskin.py` (kept with
  the project files, not in this repo).
