# Academy Manager: UX podklady pro implementaci

Balíček pro předání Claude Code. Obsahuje klikací UX prototyp (administrace + mobilní aplikace učitele), obchodní pravidla, která prototyp zachycuje, a prezentaci pro Elen.

**Cíl produktu:** WordPress plugin Academy Manager pomáhá s evidencí odučených hodin, zjednodušuje učitelům zápis hodin a usnadňuje komunikaci s payrollem (kolik se komu má zaplatit).

**Jak to číst:** `MASTER.md` v projektu zůstává zdrojem pravdy pro architekturu (WP 7.0+, PHP 8.3+, vlastní tabulky, REST API, učitelé jako vlastní účty mimo WP uživatele, PWA v 5 jazycích cs/pl/sk/de/en, audit log, ICS feedy). Tento balíček definuje **vzhled, obrazovky a obchodní pravidla**. Kde se oba dokumenty liší, platí sekce „Rozhodnutí oproti MASTER.md“ níže.

## Obsah balíčku

| Složka | K čemu |
|---|---|
| `screens/png/` | Náhled každé obrazovky (20 PNG). Začni tady. |
| `screens/html/` | Samostatné HTML každé obrazovky (inline styly, otevře se v prohlížeči, odkazy mezi obrazovkami fungují). Slouží jako reference vzhledu a textů. |
| `source-dc-original/` | Původní soubory z nástroje na návrhy (`*.dc.html`, `canvas.json` s rozmístěním na plátně). Pro implementaci nejsou potřeba. |
| `presentation/` | Prezentace pro Elen (16 slajdů, `deck.json` + `slides/*.html` + `deck.css`). Je v ní vidět, jak se funkce vysvětlují uživatelům. |

Všechna data v prototypu jsou **vymyšlená** (jména žáků a učitelů, částky, termíny). Nejsou to skutečná data ani výchozí hodnoty.

## Vizuální styl

Prototyp je ručně stylovaný, ne podle WP admin vzhledu. Doporučení: administrace ať vypadá jako prototyp (vlastní CSS pod prefixem pluginu, uvnitř WP admin obalu), mobilní PWA učitele samostatně.

- Písmo: Inter (400, 500, 600, 700).
- Barvy: pozadí `#F6F4EF`, text `#1B2430`, akcent (tmavý tyrkys) `#1F6F6B`, postranní menu `#1B2430` s aktivní položkou `#2C6E6A`, karty bílé s ohraničením `#E3DFD6` a rádiusem 12 px (admin) / 14 px (mobil), sekundární text `#5B6572`.
- Štítky stavů (text / pozadí): zelená `#14532D` / `#DCF1E3`, modrá `#1E3A8A` / `#DDE7FB`, oranžová `#7A4B00` / `#FCEBC5`, červená `#9A2B0E` / `#FDEDE7`, neutrální `#3B4350` / `#ECE9E2`.
- Rozměry obrazovek: admin 1280 px široký, mobil 390 px široký (dolní navigace Dnes, Týden, Zástup, Kalendář, Profil).
- Texty v prototypu jsou česky. Do implementace je třeba je dát do překladových souborů (cs/pl/sk/de/en pro učitelskou aplikaci).

## Obrazovky

### Administrace (správce, WordPress)

Postranní menu: Přehled, Rozvrh a lekce, Zástupy a žádosti, Výplaty, Výkazy učitelů, Sazby učitelů, Žáci a balíčky, Pravidla náhrad. Pod tím je sekce SPRÁVA (Učitelé, Prázdniny a svátky, Nastavení), která je v prototypu jen statická.

| Soubor | Obrazovka | Co ukazuje |
|---|---|---|
| `Main` | Přehled | Souhrn dne a týdne, co čeká na schválení. |
| `Rozvrh` | Rozvrh a lekce | Týdenní mřížka s lekcemi učitelů, zvýrazněná kolize termínů. |
| `Zastupy` | Zástupy a žádosti | Žádosti učitelů o zástup, schvaluje pouze správce. |
| `Vyplaty` | Výplaty | Podklady pro payroll po učitelích, sekce „Placené zrušené lekce: proč se platí“, akce Uzavřít měsíc a Exportovat pro payroll. |
| `Vykazy` | Výkazy učitelů | Měsíční tabulka po dnech pro vybraného učitele: datum, den, žák, typ lekce, délka (30/45/60 min), částka, součet, zápatí se sazbami, tisk a export. |
| `Sazby` | Sazby učitelů | Nastavení ceny za lekci 30, 45 a 60 min a za zkušební lekci zvlášť pro každého učitele, s datem platnosti. |
| `Zaci` | Žáci a balíčky | Režim žáka (škola/studio nebo doma), využité náhrady v semestru, zbývající předplacené lekce, upozornění. |
| `Pravidla` | Pravidla náhrad | Čitelné shrnutí obchodních pravidel (viz níže) a pětikrokový tok zrušení. |

### Aplikace učitele (mobil, PWA)

| Soubor | Obrazovka | Co ukazuje |
|---|---|---|
| `Prihlaseni` | Přihlášení | Přihlášení učitele (vlastní účet). |
| `Dnes` | Dnes | Dnešní lekce (odučeno / právě probíhá / další), zápis jedním klepnutím. |
| `Hotovo` | Hotovo | Potvrzení po zápisu lekce. |
| `Dochazka` | Docházka | Zápis nepřítomnosti žáka s důvodem a upozorněním na stav limitu náhrad. |
| `Zastup` | Nemohu učit | Volba „Najít zástup“ nebo „Zrušit, nahradit jindy“. |
| `Kalendar` | Kalendář | Odkaz na ICS feed pro kalendář v telefonu. |
| `Tyden` | Týden | Týdenní přehled lekcí. |
| `Detail` | Detail lekce | Karta „Stav žáka“ (náhrady, předplacené lekce). |
| `Poznamky` | Poznámky | Poznámky k lekci. |
| `Profil` | Profil | Odkazy Moji žáci a Moje hodiny a měsíční výkaz. |
| `MojiZaci` | Moji žáci | Stav jeho žáků (náhrady, předplacené lekce). Bez částek. |
| `MojeHodiny` | Moje hodiny | Jeho měsíční výkaz po dnech s částkami a součtem, jeho sazby jen v zápatí. |

Prototyp je klikací: v `screens/html/` fungují odkazy v menu, spodní navigaci a mezi obrazovkami.

## Obchodní pravidla (potvrzená zadavatelem)

**Režimy žáka**
- **Škola a studio** mají stejná pravidla. Žák má nárok na **1 náhradu za semestr na každou týdenní lekci** (chodí 2× týdně = 2 náhrady). Po vyčerpání nároku se další absence **nenahrazují**: lekce propadá z předplaceného a učitel ji má **proplacenou** (typ „Placené zrušené“).
- **Doma** (soukromě u žáka): vždy **dle domluvy s rodičem**, včetně absencí ohlášených předem. Žádný automatický limit.

**Předplacení**
- Předplacení jsou všichni žáci, liší se způsob: škola/studio platí za **semestr**, doma za **počet lekcí**. Systém eviduje zbývající lekce a upozorní, když zbývají 2 nebo méně a když je vyčerpán limit náhrad.

**Semestry**
- Termíny semestrů zadává správce na začátku každého školního roku (ve Švýcarsku se každý rok trochu liší). Na začátku každého semestru správce potvrdí, které děti pokračují.

**Zrušení učitelem**
- Buď **zástup** (učitel požádá, například při nemoci, schvaluje správce), nebo se lekce **zruší a nahradí v jiném termínu**.
- Zrušeno učitelem a nahrazeno jindy se **nezapočítává do limitu žáka**.
- Náhradní lekce je nová lekce. Stav výplaty je oddělený od stavu lekce.

**Typy lekcí ve výkazu:** Odučeno, Zástup (za jiného učitele), Placené zrušené (nad limit, propadá z předplaceného), Zkušební lekce.

**Viditelnost pro učitele:** učitel vidí stav svých žáků (využité náhrady, zbývající předplacené lekce), aby je mohl sám kontrolovat. Dnes si to píše do Excelu.

**Výplata (výkaz a sazby)**
- Každý učitel má vlastní ceník: cena za lekci **30 min, 45 min, 60 min** a zvlášť za **zkušební lekci** (cena zkušební lekce nezávisí na délce).
- Cena lekce = sazba pro její délku (není to automaticky úměrné: v ukázce Anna 32 / 45 / 58 CHF, zkušební 25 CHF).
- Měsíční výkaz: řádek za každou lekci po dnech, na konci součet (počet lekcí, čas, částka). Sazby se zobrazují **jen v zápatí tabulky**, ne ve sloupci.
- Nová sazba platí od zvoleného data. Uzavřené měsíce se nepřepočítávají. Změna sazby se zapisuje do audit logu.
- Admin měsíc zkontroluje, uzavře a exportuje podklady pro payroll (včetně důvodu u placených zrušených lekcí).

## Rozhodnutí oproti MASTER.md

Dopsat do `MASTER.md`, než se začne implementovat:

1. **Učitel vidí své částky.** Původní zadání říká, že učitelé nevidí sazby ani částky. Zadavatel to změnil: učitel vidí **svůj** měsíční výkaz s částkami (v mobilu `MojeHodiny`) a svoje sazby v zápatí. Nikdy ne cizí výkazy ani sazby. Obrazovka Moji žáci částky neukazuje.
2. **Sazby per učitel** (30/45/60 min + zkušební lekce) jsou nová položka, kterou původní zadání nemělo. Potřebuje tabulku sazeb s platností od data.
3. **Typ lekce „Zkušební lekce“** je nový typ vedle Odučeno, Zástup a Placené zrušené.

## Návrh dat (z prototypu, k doladění s `MASTER.md`)

- **teacher_rates**: teacher_id, price_30, price_45, price_60, price_trial, valid_from. Aktuální sazba pro lekci = poslední záznam s `valid_from` ≤ datum lekce. Částka lekce se po uzavření měsíce ukládá s lekcí (snapshot), aby se při změně sazby nezměnila historie.
- **Lekce**: typ (taught / substitution / paid_cancelled / trial), délka v minutách (30/45/60), žák, učitel, datum, případně původní učitel u zástupu, důvod u placené zrušené.
- **Žák**: režim (school_studio / home), semestr, počet týdenních lekcí (určuje počet náhrad), využité náhrady, předplacené lekce (celkem a zbývá).
- **Semestr**: začátek, konec, školní rok, seznam pokračujících žáků.
- **Měsíc výplaty**: stav (otevřený / uzavřený / exportovaný), uzavření přepíná výkazy do pouze čtení.
- Každá změna sazby, uzavření měsíce a schválení zástupu jde do audit logu.

## Upozornění k prototypu

- Čísla na obrazovce **Výplaty** (například Anna 38 lekcí, 1 520 CHF za prosinec) a ve **Výkazech** (Anna 18 lekcí, 764 CHF za listopad) jsou dvě různé vymyšlené ukázky a spolu nesedí. Počítat se má vždy z lekcí a sazeb.
- Na obrazovkách `Vykazy` a `MojeHodiny` jsou tlačítka Tisk, Export do Excelu a záložky učitelů jen vizuální (neklikací).
- Sekce SPRÁVA v menu (Učitelé, Prázdniny a svátky, Nastavení) není nakreslená. Je to jen položka menu.
- Vizuálně byly zkontrolované obrazovky při vzniku. Po pozdějších úpravách se kontrolovaly až PNG z tohoto balíčku.
- Sloupec „Dnes“ v posledním slajdu prezentace (kromě Excelu u zápisu hodin) je domněnka o současném stavu, ne ověřený fakt.

## Doporučený postup implementace

1. Projít `screens/png/` a tento soubor, shodnout se s `MASTER.md` na položkách z části Rozhodnutí.
2. Datový model a pravidla (limity náhrad podle režimu žáka, semestry, předplacené lekce, sazby) dříve než obrazovky. Pravidla jdou psát jako testovatelné funkce bez UI.
3. Aplikace učitele (Dnes, Docházka, Zástup), pak admin (Rozvrh, Zástupy), nakonec Výkazy, Sazby a Výplaty s exportem pro payroll.
4. Texty od začátku přes překladové soubory (cs/pl/sk/de/en pro učitele).
