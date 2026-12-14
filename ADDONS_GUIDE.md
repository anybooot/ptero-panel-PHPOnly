# Ghid Complet pentru Sistemul de Addonuri

Acest panel include un **sistem integrat de addonuri** bazat pe fișiere unice `.php`.  
Poți descărca addonuri sau trimite sugestii pentru addonuri noi de pe: **http://maynathosting.ct.ws/ptero/addons**

---

## 1. Cum funcționează sistemul de addonuri

- Toate addonurile se păstrează în folderul `addons/` din rădăcina panelului (creat automat dacă nu există).
- Fiecare addon este **un singur fișier `.php`** (ex: `addons/tema-neon.php` sau `addons/banner-anunt.php`).
- Starea fiecărui addon (**activ** / **inactiv**) este salvată automat în `addons/.addons_state.json`. Nu este nevoie de migrări în baza de date.
- Folderul `addons/` este protejat cu `.htaccess` și `index.html` pentru a împiedica accesul direct din browser la fișierele `.php`.
- La pornirea aplicației (`Application::bootstrap()`), `AddonManager::boot()` încarcă în siguranță toate addonurile **active**. Erorile aruncate de un addon sunt prinse (`try/catch`), astfel încât un addon defect să nu blocheze întreg panelul sau pagina **Admin → Addons**.
- Addonurile proaspăt încărcate (upload) pornesc implicit ca **Inactive**, pentru a putea verifica compatibilitatea înainte de activare.

### Gestionarea din Admin Panel
Accesează **Admin → Addons** (din sidebar-ul vertical din stânga):
- Vezi statisticile: **Installed Addons** (total), **Active**, **Inactive**, **Compatibility Errors**.
- **Get Addons** / **Suggest an Addon**: linkuri directe către `http://maynathosting.ct.ws/ptero/addons`.
- **Upload Addon**: încarci direct un fișier `.php` (max 5 MB). Se verifică extensia `.php`, prezența `<?php` și sintaxa PHP (dacă `php -l` este disponibil).
- **Activate / Deactivate**: activezi sau dezactivezi addonul cu fereastră de confirmare.
- **Delete**: ștergi permanent fișierul `.php` de pe disc (cu fereastră de confirmare).

---

## 2. Structura exactă a unui fișier addon (`.php`)

Fiecare fișier addon **trebuie să returneze un array asociativ PHP** (`return [ ... ];`):

```php
<?php

declare(strict_types=1);

return [
    // Identificator unic (litere mici, cifre, cratimă sau underscore)
    'id'          => 'exemplu-addon',

    // Numele afișat în Admin -> Addons
    'name'        => 'Exemplu Addon',

    // Versiunea addonului (semver recomandat)
    'version'     => '1.0.0',

    // Autorul addonului
    'author'      => 'Numele Tau',

    // Descriere scurtă
    'description' => 'Adaugă un banner informativ și un stil personalizat în panel.',

    // Tipul addonului:
    //   'feature' -> adaugă funcționalități / UI / rute
    //   'theme'   -> schimbă tema panelului (adaugă automat 'theme' la 'provides')
    //   'mixed'   -> combină tema și funcționalități
    'type'        => 'feature',

    // URL opțional (ex. pagina addonului)
    'url'         => 'http://maynathosting.ct.ws/ptero/addons',

    // Cerințe de compatibilitate (opțional)
    'requires'    => [
        'php'    => '>=8.0',   // Ex: '>=8.1', '<=8.4', '8.2.0'
        'panel'  => '>=1.0.0', // Versiunea panelului (AddonManager::PANEL_VERSION)
        'addons' => [],        // Lista de ID-uri de addonuri necesare (ex: ['core-helper'])
    ],

    // Lista de ID-uri cu care acest addon NU este compatibil (opțional)
    'conflicts'   => [
        // 'alt-addon-id',
    ],

    // Capabilități exclusive oferite (opțional).
    // Dacă două addonuri oferă aceeași capabilitate (ex: 'theme'),
    // vor fi marcate automat ca incompatibile între ele!
    'provides'    => [
        // 'theme',
    ],

    // CSS injectat automat în <head> (string sau callable care returnează string)
    'css'         => '',

    // HTML injectat automat în <head> (string sau callable)
    'head_html'   => '',

    // JavaScript injectat automat înainte de </body> (string sau callable)
    'js'          => '',

    // HTML injectat automat înainte de </body> (string sau callable)
    'body_html'   => '',

    // Hook-uri UI disponibile (string sau callable care returnează HTML)
    'hooks'       => [
        // 'head'               => fn() => '...',
        // 'body_start'         => fn() => '...',
        // 'navbar_right'       => fn() => '...',
        // 'dashboard_top'      => fn() => '...',
        // 'admin_sidebar'      => fn() => '...',
        // 'admin_overview_top' => fn() => '...',
        // 'footer'             => fn() => '...',
        // 'body_end'           => fn() => '...',
    ],

    // Linkuri adăugate automat în sidebar-ul vertical din Admin (opțional)
    'admin_nav'   => [
        // [
        //     'label' => 'Pagina Mea',
        //     'url'   => '/admin/pagina-mea',
        //     'tab'   => 'pagina-mea',
        //     'icon'  => '★', // opțional (HTML/SVG sau emoji)
        // ],
    ],

    // Rute personalizate în Router (opțional)
    'routes'      => function (\Pterodactyl\Core\Router $router): void {
        // $router->get('/admin/pagina-mea', function ($request) { ... });
    },

    // Callback-uri de ciclu de viață (opțional)
    'boot'        => function (): void {
        // Rulează la fiecare request când addonul este activ
    },
    'on_enable'   => function (): void {
        // Rulează o singură dată la activare
    },
    'on_disable'  => function (): void {
        // Rulează o singură dată la dezactivare
    },
    'on_delete'   => function (): void {
        // Rulează chiar înainte ca fișierul .php să fie șters de pe disc
    },
];
```

> **Notă:** Doar `return [ ... ];` este obligatoriu. Dacă lipsește `id` sau `name`, sistemul le generează automat din numele fișierului.

---

## 3. Lista completă a hook-urilor UI

| Hook | Unde se afișează |
| --- | --- |
| `head` | În `<head>`, după `<style id="ptero-addon-styles">` |
| `body_start` | Imediat după deschiderea `<body>` |
| `navbar_right` | În bara de sus, în partea dreaptă (lângă badge-ul de admin / profil) |
| `dashboard_top` | Deasupra titlului "Servers" pe Dashboard-ul clientului |
| `admin_sidebar` | La finalul sidebar-ului vertical din Admin |
| `admin_overview_top` | Pe pagina **Admin → Overview**, sub titlu și deasupra cardurilor cu statistici |
| `footer` | După conținutul principal, înainte de toast-uri și scripturi |
| `body_end` | Înainte de `</body>` (urmat de `body_html` și `js`) |

---

## 4. Sistemul de compatibilitate și erori

Sistemul (`AddonManager::evaluateCompatibility()`) verifică automat toate addonurile instalate și afișează o **eroare roșie de compatibilitate** direct pe cardul fiecărui addon afectat:

1. **Conflict explicit (`conflicts`)**:
   - Dacă Addon A are `'conflicts' => ['addon-b']`, ambele addonuri (A și B) afișează eroare de incompatibilitate.
   - Activarea lui A este **blocată** cât timp B este activ (și invers).
2. **Conflict de capabilitate exclusivă (`provides`)**:
   - Dacă două addonuri au aceeași valoare în `'provides'`, sunt marcate ca incompatibile între ele.
   - Toate addonurile cu `'type' => 'theme'` primesc automat `'provides' => ['theme']`, deci **nu poți avea două teme active în același timp** și fiecare temă va arăta eroarea de incompatibilitate cu celelalte teme instalate.
3. **ID duplicat**:
   - Dacă două fișiere `.php` declară același `'id'`, ambele primesc eroare de compatibilitate.
4. **Versiune PHP / Panel (`requires.php`, `requires.panel`)**:
   - Dacă versiunea curentă de PHP sau de panel nu satisface cerința, se afișează eroare și activarea este blocată.
5. **Dependențe lipsă (`requires.addons`)**:
   - Dacă un addon necesită alt addon care nu este instalat, apare o eroare.
   - Dacă addonul necesar este instalat dar inactiv, apare o notificare galbenă.
6. **Erori de încărcare / sintaxă**:
   - Dacă fișierul nu returnează un array PHP sau aruncă o excepție, eroarea este afișată direct pe card.

---

## 5. Exemplu 1: Addon de tip Feature (banner de anunț + link în Admin)

Salvează ca `addons/anunt-panel.php`:

```php
<?php

declare(strict_types=1);

return [
    'id'          => 'anunt-panel',
    'name'        => 'Anunț Dashboard',
    'version'     => '1.0.0',
    'author'      => 'Maynat Hosting',
    'description' => 'Afișează un banner de anunț în partea de sus a dashboard-ului.',
    'type'        => 'feature',
    'requires'    => [
        'php'   => '>=8.0',
        'panel' => '>=1.0.0',
    ],
    'hooks' => [
        'dashboard_top' => function (): string {
            return '<div class="alert" style="background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.35); color: #a7f3d0; margin-bottom: 18px;">'
                . '<strong>Anunț:</strong> Bine ai venit pe panel! Addonul funcționează corect.'
                . '</div>';
        },
    ],
];
```

---

## 6. Exemplu 2: Addon de tip Theme (schimbarea temei prin CSS)

Salvează ca `addons/tema-emerald.php`:

```php
<?php

declare(strict_types=1);

return [
    'id'          => 'tema-emerald',
    'name'        => 'Emerald Dark Theme',
    'version'     => '1.0.0',
    'author'      => 'Maynat Hosting',
    'description' => 'Temă întunecată cu accente verzi emerald.',
    'type'        => 'theme', // Adaugă automat provides: ['theme']
    'css'         => <<<CSS
:root {
    --bg-base: #07120e;
    --bg-navbar: #0b1b15;
    --bg-subnav: #0d2019;
    --bg-card: #10261e;
    --bg-surface: #143026;
    --color-primary: #10b981;
    --color-primary-hover: #34d399;
    --border-color: rgba(16, 185, 129, 0.18);
    --border-color-hover: rgba(16, 185, 129, 0.38);
}
CSS,
];
```

Dacă încarci și o a doua temă (ex: `addons/tema-purple.php` cu `'type' => 'theme'`), sistemul va afișa automat o **eroare de incompatibilitate** pe ambele carduri: ambele oferă `theme`, așa că doar una poate fi activă la un moment dat.

---

## 7. Exemplu 3: Addon cu rută proprie și intrare în sidebar-ul Admin

```php
<?php

declare(strict_types=1);

use Pterodactyl\Core\Request;
use Pterodactyl\Core\Response;
use Pterodactyl\Core\Router;
use Pterodactyl\Core\View;
use Pterodactyl\Middleware\AdminMiddleware;
use Pterodactyl\Middleware\AuthMiddleware;

return [
    'id'          => 'info-server-php',
    'name'        => 'PHP Info Tool',
    'version'     => '1.0.0',
    'author'      => 'Developer',
    'description' => 'Adaugă o pagină dedicată în Admin pentru versiunea PHP și extensii.',
    'type'        => 'feature',

    'admin_nav' => [
        [
            'label' => 'PHP Info',
            'url'   => '/admin/php-info-addon',
            'tab'   => 'php-info-addon',
        ],
    ],

    'routes' => function (Router $router): void {
        $router->group(['prefix' => '/admin', 'middleware' => [AuthMiddleware::class, AdminMiddleware::class]], function (Router $r) {
            $r->get('/php-info-addon', function (Request $request): Response {
                $user = $request->getAttribute('user');
                $content = '<div class="card"><div class="card-header">PHP Environment</div>'
                    . '<div class="card-body">PHP Version: <strong>' . View::e(PHP_VERSION) . '</strong></div></div>';
                return Response::html($content);
            });
        });
    },
];
```

---

## 8. Recomandări de securitate

1. **Încarcă doar addonuri de încredere** (ex: de pe `http://maynathosting.ct.ws/ptero/addons` sau scrise de tine). Un addon `.php` are acces complet la mediul PHP al panelului.
2. Folosește întotdeauna `View::e(...)` pentru a escapa textele dinamice afișate în HTML.
3. Pentru rutele din `/admin`, adaugă middleware-urile `AuthMiddleware::class`, `AdminMiddleware::class` (și `CsrfMiddleware::class` pentru `POST`).
4. Asigură-te că serverul web are permisiuni de scriere pe folderul `addons/` (necesar pentru upload, salvare stare `.addons_state.json` și ștergere).
