=== Breakdance Elements by Miki ===
Contributors: mikulaspolak
Requires at least: 6.0
Requires PHP: 8.2
Stable tag: 1.43.0
License: Proprietary - All rights reserved

Vlastné Breakdance prvky vytvorené v Breakdance Element Studio alebo ručne. Všetky sa v paneli pridávania prvkov zobrazujú v samostatnej sekcii **Elements by Miki**.

== Inštalácia ==

1. Vo WordPresse otvor Pluginy -> Pridať nový plugin -> Nahrať plugin.
2. Nahraj ZIP vytvorený skriptom build-release.ps1 a plugin aktivuj (vyžaduje aktívny Breakdance).
3. Otvor stránku v Breakdance, obnov editor a v paneli pridávania prvkov nájdi sekciu Elements by Miki.
4. Nové elementy cez Element Studio: New element -> umiestnenie Miki Elements. Nevyberaj priečinok Breakdance, pretože aktualizácia Breakdance môže jeho súbory prepísať.

== Element: Memories (Spomienky) ==

Mriežka kariet so spomienkami (nadpis sekcie a odkaz „Ďalšie spomienky“ si pridaj zvlášť ako bežné prvky Breakdance).

- Repeater kariet: obrázok (+ voliteľný alt), avatar autora, autor, nadpis, farebný štítok, voliteľný citát a text.
- Bez avatara sa zobrazí kruh s iniciálou autora. Bez obrázka sa obrázkový blok nezobrazí.
- Alt obrázka: vlastný alt z karty, inak alt z knižnice médií, inak prázdny (dekoratívny obrázok).
- Najviac 99 kariet; Breakdance neponúka UI limit pre repeater, preto je v editore upozornenie a limit vynucuje šablóna.
- Masonry cez CSS columns, poradie pokračuje zhora nadol v stĺpcoch. Režim stĺpcov: automatický (minimálna šírka karty) alebo manuálny (počet stĺpcov); obe hodnoty sú responzívne podľa breakpointov Breakdance.
- Dizajn: pozadie, farby, zaoblenie, počet riadkov textu; prepínače pre náklon kariet, lepiacu pásku a jemný hover (bez JavaScriptu, rešpektuje `prefers-reduced-motion`).

== Element: Featured Image (Ilustračný obrázok) ==

Zobrazí náhľadový obrázok (featured image) aktuálneho príspevku. Určený do šablóny článku; v šablóne stačí element vložiť, obrázok nastavuješ v príspevku.

- Obrázok sa dosadí na fronte PHP výstupným filtrom (`elements/Featured_Image_Ilustracny_obrazok/featured-image.php`, načítaný z hlavného súboru pluginu) len na jednotlivých príspevkoch/stránkach (`is_singular()`). Šablóna elementu vypisuje len značku `<!--miki-featured-image:...-->`, ktorú filter nahradí `<img>`. Element preto ukazuje obrázok aktuálnej stránky, nie položky v slučke (Loop).
- Predvolená veľkosť súboru je Full size (plné rozlíšenie, `srcset` ponúka aj menšie veľkosti); v nastaveniach sa dá zmeniť na Extra large / Large.
- V editore Breakdance sa náhľad načíta skriptom `featured-image-editor.js` (len pre prihlásených s `edit_posts`) cez AJAX `miki_featured_image_preview`: obrázok príspevku, ktorý canvas práve zobrazuje (pri úprave šablóny článku je to zvolený náhľadový príspevok; ID dodá PHP cez `get_queried_object_id()`), inak najnovší príspevok s náhľadovým obrázkom. Ak sa nenájde žiadny, zostane zástupný rámik.
- Bez náhľadového obrázka sa na fronte nezobrazí nič (ani rámik). V editore sa namiesto obrázka zobrazí zástupný rámik s vybraným vizuálom.
- Vizuál (Design -> Visual): Žiadny, 1, 2, 3. Fotka je orezaná SVG maskou (`mask`) s takmer obdĺžnikovým tvarom, jemne šikmými hranami a nerovnakými rohmi; tieň je `drop-shadow`. Za fotkou je vždy jeden oblý tvar s pevnou farbou `#CDDFE7`, ktorý ide diagonálne cez celé pozadie a vykukuje len v dvoch protiľahlých rohoch. Hodnoty `none`, `v1`..`v3` sú uložené v obsahu stránok, nemeň ich; neznáma uložená hodnota (napr. staré `v4`/`v5`) sa zobrazí ako Vizuál 1.
- Tvar sa prispôsobí pomeru strán obrázka (maska aj tvary v pozadí sa škálujú cez `cqw`, bez JavaScriptu). Extrémne pomery mimo 9:16 až 21:9 sa orežú.
- Orezanie (Design -> Image crop): pomer strán (Pôvodný, 1:1, 4:3, 3:2, 16:9, 21:9, 2:1, 3:4, 2:3, 9:16, Vlastný), prispôsobenie (Cover / Contain / Fill; responzívne) a vodorovná a zvislá poloha orezu v % (responzívne). Ovládače sa zobrazia, ak pomer nie je Pôvodný. Mení sa len CSS vlastnosť `aspect-ratio`, `object-fit` a `object-position` na `<img>`; automatické orezanie extrémnych pomerov (`--fi-auto-ratio`) platí len pri pomere Pôvodný.
- Nastavenia: maximálna šírka, zarovnanie (responzívne), veľkosť súboru obrázka, odsadenie, zaoblenie (len pri vizuáli Žiadny), tieň, animácia pri načítaní (rešpektuje `prefers-reduced-motion`).
- Obrázok sa načítava `eager` s `fetchpriority="high"` (ilustrácia je zvyčajne v hornej časti článku).

== Element: Google Calendar (Google kalendár) ==

Vložený verejný Google kalendár (iframe) s rovnakým vzhľadom ako pôvodný skript z webu.

- Obsah: ID kalendára a názov iframe (pre čítačky obrazovky). Kalendár musí byť verejný.
- Dizajn: výška (responzívna, predvolene 600 px), akcentová farba kalendára (len `#RRGGBB`, inak sa použije `#537891`) a farba pozadia.
- Iframe sa načíta len na obrazovkách od 1024 px (`elements/Google_Calendar_Google_kalendar/google-calendar.js`); v editore sa načíta vždy.
- Nadpis sekcie a odkaz na celý kalendár si pridaj zvlášť ako bežné prvky Breakdance.

== Element: Google Upcoming Events (Google najbližšie udalosti) ==

Zoznam najbližších udalostí z verejného Google kalendára (dátum, názov, deň a čas).

- Obsah: ID kalendára, Google API kľúč, počet udalostí na desktope (od 1024 px, predvolene 6) a na tablete/mobile (predvolene 4), texty pre prázdny zoznam, chybu a udalosť bez názvu.
- API kľúč nie je súčasťou pluginu; vkladá sa v editore a je viditeľný v zdrojovom kóde stránky. V Google Cloud Console ho obmedz na Google Calendar API a referrer webu (napr. `mamateyka.sk/*`).
- Udalosti sa načítajú v prehliadači (`google-upcoming-events.js`) cez Google Calendar API; názvy sa vkladajú ako text (nie HTML). Časy sa zobrazujú v časovej zóne Europe/Bratislava.
- Dizajn: farby pozadia a textu dátumu, vedľajšieho textu a oddeľovacej čiary.

== Element: Toast (Oznámenie) ==

Plávajúce oznámenie v hornej časti stránky (nahrádza skript z priečinka Script - Toast). Vlož ho na stránku alebo do šablóny; predvolené nastavenia zodpovedajú pôvodnému oznámeniu „Mamateyka 30 rokov“.

- Obsah: ikona (znak), nadpis, text, tlačidlo (text, odkaz, nová karta) a popis tlačidla zavrieť. Ikonu aj tlačidlo možno vypnúť; tlačidlo sa nezobrazí bez textu alebo odkazu.
- Správanie: zatvorenie tlačidlom × alebo potiahnutím do strany (swipe). Voliteľne sa po zatvorení alebo kliknutí na tlačidlo oznámenie v tej istej relácii prehliadača (`sessionStorage`) už nezobrazí; kľúč je „ID oznámenia“ (predvolene `top-toast-seen`), pre každé oznámenie nastav iné.
- Dizajn: vzdialenosť od hora (desktop a mobil do 600 px), maximálna šírka, z-index, zaoblenie, tieň, veľkosť nadpisu a textu, farby (pozadie, text, akcent, hover tlačidla, znak ikony, text tlačidla, tlačidlo zavrieť).
- Skript `elements/Toast_Oznamenie/toast.js` je rovnaký pre všetky inštancie. V editore sa oznámenie zobrazuje ako bežný blok (nie ako plávajúce), aby sa dalo vybrať a upravovať; animácia rešpektuje `prefers-reduced-motion`.
- Odkaz tlačidla je obyčajné textové pole (bez výberu stránky z Breakdance).

== Element: Section Navigation (Navigácia sekcií) ==

Navigácia po sekciách stránky (nahrádza skript z priečinka Script - Navigation mobile bar). Jeden element, vlož ho kamkoľvek do ľubovoľnej Sekcie stránky; lišta sa sama pripne pod hlavičku. Menu sa vytvorí automaticky zo všetkých prvkov, ktorých ID začína na `sekcia-`, v poradí na stránke. Žiadny okolitý Div ani Rich Text netreba.

- Hranica je rovnaká ako pri menu v hlavičke webu: do 1023 px (hamburger, hlavička 60 px) a od 1024 px (menu v hlavičke, hlavička 71 px). Lišta je pripnutá pod hlavičkou na každej šírke, líši sa len odsadenie a doplnky na PC.
- **Mobil a tablet (do 1023 px):** lišta je hneď po načítaní pripnutá pod hlavičkou (`position: fixed`, 60 px od okraja), aj keď je element vložený nižšie; na jeho mieste v texte nezostane medzera a stránka si miesto pre lištu rezervuje navrchu (`main:has(...)` s odsadením 49 px, od 768 px 52 px). Správanie je 1:1 podľa pôvodného skriptu: klik plynulo skroluje na sekciu s odsadením 25 px (URL sa nemení), aktívna položka sa určuje podľa polohy sekcie vzhľadom na 25 % výšky okna, do 767 px sa lišta po zmene zvýraznenia vycentruje na aktívnu položku (len posunom samotnej lišty) a 1 s po kliku sa jej vodorovná poloha nemení. Pri načítaní nie je aktívna žiadna položka. Pre priame odkazy `#sekcia-...` platí `scroll-padding-top: 50px`.
- **PC (od 1024 px):** rovnaká lišta, pripnutá pod hlavičkou (`position: fixed`, 71 px od okraja, 52 px vysoká) hneď po načítaní, aj keď je element vložený nižšie. Menu je zarovnané so stĺpcom obsahu stránky, aktívna sekcia je podčiarknutá (`aria-current`). Stránka si navrchu rezervuje 52 px (`main:has(...)`), aby lišta neprekrývala nadpis. Na konci lišty je tlačidlo „späť hore“, ktoré sa zobrazí až po odskrolovaní o 300 px (jeho miesto je rezervované, menu sa nehýbe). Ak sa položky nezmestia do jedného riadka, lišta dostane šípky na posun.
- Klik na PC: sekcia sa zarovná tesne pod hlavičku a lištu (asi 123 px), adresa sa zmení na `#sekcia-…` (dá sa zdieľať), fokus ide na sekciu, zvýraznenie hneď skočí na kliknutú položku a pri zapnutom obmedzení animácií (`prefers-reduced-motion`) je skrol okamžitý. Pre priame odkazy platí `scroll-padding-top: 124px`.
- Text položky: pole pre danú sekciu v paneli „Menu item texts“, ak je prázdne, použije sa text vytvorený z ID (`sekcia-orientacne-dni` -> „Orientacne dni“).
- Panel „Menu item texts“ sa vytvára dynamicky podľa upravovanej stránky: pri otvorení editora element prečíta uložený obsah stránky (`\Breakdance\Data\get_tree`), nájde všetky prvky s ID `sekcia-…` (ID z poľa ID alebo z vlastného atribútu `id`, v poradí na stránke) a pre každý vytvorí textové pole. Popis poľa je ID sekcie, sivý placeholder je text z ID, ktorý sa použije, ak nič nenapíšeš; ak do poľa niečo napíšeš, nahradí ho. Uložené texty sa ukladajú pod `content.labels.<ID sekcie s „_“ namiesto „-“>`; pole `content.buttons.heading` z verzie 1.40.0 sa už nepoužíva a ignoruje sa. Keď sekciu odstrániš, jej pole zmizne a uložený text sa ignoruje.
- Zoznam sa obnoví až pri ďalšom otvorení editora (Breakdance nevie meniť panel počas úprav): po pridaní alebo premenovaní sekcie stránku ulož a editor načítaj znova. Prvky z globálnych blokov alebo šablón sa v uloženom obsahu stránky nenachádzajú, takže pre ne pole v paneli nevznikne.
- Vzhľad lišty: priesvitné biele pozadie rovnaké ako hlavička (približne 78 %: 56 % pozadie hlavičky + 50 % biela vrstva) s rozmazaním (blur 10 px), 2 px čiara `#CDDFE7` navrchu (oddeľuje lištu od hlavičky, ako pri pôvodnej lište), padding 2 px 10 px, výška 49 px (do 767 px) a 52 px (od 768 px) vrátane čiary, z-index 5, vodorovne posúvateľné menu bez posuvníka (do 1023 px s jemným fade na okraji, kde sú ešte ďalšie položky; od 1024 px majú túto úlohu šípky). Hover pre myš: neaktívna položka sa podčiarkne (50 % brand farba) a mierne stmavne; aktívna sa nemení. Farba je brand primary farba Breakdance (`--bde-brand-primary-color`, záložne `#537891`), písmo sa zdedí zo stránky.
- Duplicitné ID sa v menu zobrazí raz (platí prvý prvok); prvky bez rozloženia (`display: none`) sa preskočia. Ak stránka žiadne sekcie nemá, element sa na fronte skryje a rezervované miesto navrchu sa uvoľní. Na stránke počítaj s jedným elementom.
- Skript `elements/Section_Navigation_Navigacia_sekcii/section-navigation.js` je rovnaký pre všetky inštancie. V editore je lišta bežný blok (nie pripnutá) s odkazmi na každej šírke, aby sa dal element vybrať a upraviť; pri zmene sekcií na stránke sa obnoví.
- Lišta je `position: fixed`, preto nesmie mať žiadneho predka s `transform` alebo `filter` (vtedy by sa prilepila k predkovi, nie k oknu). Rezervácia miesta navrchu predpokladá, že obsah stránky je v prvku `main` (tak je to na webe).

== Aktualizácie Breakdance a WordPressu ==

- Plugin je samostatný priečinok `wp-content/plugins/breakdance-elements-by-miki/`. Aktualizácia Breakdance ani WordPressu ho neprepíše; prepísal by ho len Breakdance priečinok, preto elementy nikdy neukladaj do umiestnenia Breakdance.
- Obsah stránok je uložený v databáze. Ukladá sa slug elementu (`BreakdanceElementsByMiki\MemoriesSpomienky`) a cesty polí (napr. `content.memories.items[].heading`). **Tieto slugy ani cesty nikdy nemeň ani nepremenúvaj**, inak stránky stratia obsah. Názov v paneli, texty polí a CSS sa meniť môžu. Nové polia pridávaj len ako nepovinné s bezpečnou predvolenou hodnotou.
- Ak plugin deaktivuješ alebo zmažeš, elementy na stránkach sa zobrazia ako chýbajúce (dáta v databáze ostanú a po opätovnej aktivácii sa vrátia).
- Po nahratí novej verzie ZIPu vyprázdni/regeneruj cache CSS v nastaveniach Breakdance (presný názov možnosti over v 2.8.3) a cache stránky/CDN, aby sa načítal nový CSS elementu.
- Zdrojom pravdy je repozitár. ZIP prepíše celý priečinok pluginu, preto zmeny z Element Studio na serveri najprv stiahni do repozitára, inak sa stratia.
- Po väčšej aktualizácii Breakdance (nová hlavná verzia) plugin zobrazí upozornenie; skontroluj elementy v editore a na fronte. Plugin používa len stabilné časti API (`Element`, `c()`, `registerCategory`, `registerSaveLocation`) a pri chýbajúcom Breakdance sa nenačíta.
- Pred aktualizáciou Breakdance urob zálohu databázy a súborov.

== Preklady ==

Texty v editore sú v kóde po anglicky cez `t('...')`. Slovenčina (podľa jazyka používateľa v editore) je v `languages/sk_SK.php`. Kľúč musí byť presne rovnaký ako anglický text. Názov elementu: Memories (sk: Spomienky).

== Pridanie ďalšieho elementu ==

Každý element je samostatný priečinok `elements/<Názov>/` (`element.php`, `html.twig`, `css.twig`, `default.css`) a nesmie závisieť od iných elementov. Breakdance ho načíta automaticky, nič sa neregistruje centrálne. Použi kostru z `Templates/Element Skeleton/` (nie je súčasťou ZIPu), nastav `category()` na `miki-elements`, vlastný CSS prefix `miki-<názov>__` a unikátnu triedu/slug. Pred zmenami v Element Studio urob commit alebo zálohu; tlačidlo Delete v Studiu súbory odstráni.

== Vývoj a vydanie ==

Breakdance Element Studio zapisuje elementy do `elements/`, makrá do `macros/` a presety do `presets/`. Vydanie vytvoríš spustením `build-release.ps1` z priečinka projektu. Skript automaticky zvýši minor verziu a nastaví patch na nulu v hlavnom PHP súbore aj `Stable tag` v tomto súbore; výsledný ZIP bude v `Releases/`.

Cieľ: Breakdance 2.8.3, WordPress 7.1.4, PHP 8.2.


== Changelog ==

= 1.0.0 =
- Základný plugin a Element Studio umiestnenia pre prvky, makrá a presety.
= 1.1.0 =
- Prvý hotový element Memories - Spomienky.
= 1.2.0 =
- Samostatná sekcia Elements by Miki v paneli prvkov.
- Memories - Spomienky prepracovaný: funkčné načítanie šablón a CSS, registrácia v Element Studio, ikona, karty s avatarom, štítkom, náklonom a páskou, opravená schéma dropdownu a responzívnych polí.
= 1.3.0 =
- Element sa volá Memories (sk: Spomienky); texty v editore sú po anglicky so slovenským prekladom v pluguine.
- Upozornenie po aktualizácii na novú hlavnú verziu Breakdance, dokumentácia aktualizácií.
= 1.31.0 =
- Nové elementy Google Calendar (Google kalendár) a Google Upcoming Events (Google najbližšie udalosti) nahrádzajú skripty z priečinka Script - Calendar.
= 1.33.0 =
- Nový element Toast (Oznámenie) nahrádza skript z priečinka Script - Toast.
= 1.36.0 =
- Nový element Section Navigation (Navigácia sekcií) nahrádza skript z priečinka Script - Navigation mobile bar.
= 1.38.0 =
- Section Navigation: vlastné priesvitné pozadie a prilepenie pod hlavičku (mobil a tablet do 1119 px, sticky do 1023 px), opravené vodorovné posúvanie a „vracanie“ stránky pri kliku, skrytie na desktope. Panel „Menu item texts“ sa pri otvorení editora vytvorí zo sekcií `sekcia-…` uloženej stránky (pole pre každú sekciu, predvolený text z ID ako placeholder).
= 1.39.0 =
- Section Navigation: pozadie lišty rovnaké ako hlavička (približne 78 % biela s rozmazaním). Z UI odstránené „Manual overrides“ (texty sa zadávajú len v „Menu item texts“; už uložené ručné prepisy sa ignorujú) aj „Distance from top“ (pevných 60 px); kratší úvodný popis.
= 1.40.0 =
- Section Navigation: jeden element pre mobil aj PC s hranicou ako pri menu v hlavičke (1023/1024 px). Do 1023 px je lišta pripnutá pod hlavičkou hneď po načítaní, aj keď je element vložený nižšie. Od 1024 px boli na mieste elementu tlačidlá a po ich odskrolovaní sa pod hlavičkou vysunula tenká lišta s aktívnou sekciou a tlačidlom späť hore. Nové voliteľné pole „Heading above the buttons“. Lišta má navrchu 2 px čiaru `#CDDFE7` ako pôvodná lišta.
= 1.41.0 =
- Section Navigation: tlačidlá na PC boli odstránené (aj pole „Heading above the buttons“; už uložená hodnota sa ignoruje). Aj od 1024 px je rovnaká lišta ako na mobile, pripnutá pod hlavičkou (71 px) hneď po načítaní, zarovnaná so stĺpcom obsahu; stránka si pre ňu navrchu rezervuje 52 px. Tlačidlo „späť hore“ sa zobrazí až po krátkom odskrolovaní (300 px) a jeho miesto je rezervované, takže sa menu nehýbe. V editore je lišta bežný blok s odkazmi.
= 1.42.0 =
- Section Navigation: odkazy v lište majú hover pre myš (jemné podčiarknutie a o niečo tmavšia farba; aktívna položka sa nemení, na dotykových zariadeniach sa hover nepoužíva). Posuvné menu do 1023 px má na okraji jemný fade tam, kde sú ešte ďalšie položky (vpravo na začiatku, vľavo po posunutí, na konci už len vľavo).
