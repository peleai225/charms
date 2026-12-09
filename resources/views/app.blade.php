<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        $siteName      = \App\Models\Setting::get('site_name', config('app.name', 'Chamse'));
        $siteFavicon   = \App\Models\Setting::get('favicon');
        $metaPixelId   = \App\Models\Setting::get('meta_pixel_id');
        $tiktokPixelId = \App\Models\Setting::get('tiktok_pixel_id');
        $ga4Id         = \App\Models\Setting::get('ga4_id');

        // OG / Social preview — rendered server-side so WhatsApp/Facebook crawlers see them
        $ogTitle  = $siteName;
        // meta_description n'a pas d'écran d'admin : on retombe sur la description des paramètres généraux
        $ogDesc   = \App\Models\Setting::get('meta_description') ?: \App\Models\Setting::get('site_description', '');
        $ogImage  = $siteFavicon ? asset('storage/' . $siteFavicon) : '';
        $ogUrl    = url()->current();
        $ogType   = 'website';

        // URL canonique : sans les paramètres (tri, filtres, pub), sauf la liste scolaire choisie
        $canonical = request()->routeIs('school-lists.index') && request()->filled('liste')
            ? url()->current() . '?liste=' . (int) request('liste')
            : url()->current();
        // Pages privées ou sans intérêt pour Google
        $noIndex = request()->is('panier*', 'commander*', 'checkout*', 'mon-compte*', 'connexion*', 'inscription*', 'mot-de-passe*', 'recherche*')
            || (request()->routeIs('shop.index') && request()->filled('search'));

        try {
            // Aperçu par défaut : la grande bannière d'accueil, sinon le logo (le favicon est trop petit)
            $ogDefault = \App\Models\Banner::active()->position('home_hero')->orderBy('order')->value('image')
                ?? \App\Models\Setting::get('logo');
            if ($ogDefault) {
                $ogImage = asset('storage/' . $ogDefault);
            }

            if (request()->routeIs('school-lists.index') && request()->filled('liste')) {
                // Les parents partagent la liste dans les groupes WhatsApp de classe
                $ogList = \App\Models\SchoolList::active()->withCount('items')->find((int) request('liste'));
                if ($ogList) {
                    $ogTitle = 'Liste scolaire ' . $ogList->class_name . ' — ' . $ogList->school;
                    $ogDesc  = $ogList->items_count . ' article(s). Décochez ce que vous avez déjà et commandez le reste en ligne chez ' . $siteName . '.';
                }
            } elseif (request()->routeIs('school-lists.index')) {
                $ogTitle = 'Listes scolaires — ' . $siteName;
                $ogDesc  = "Retrouvez la liste de fournitures de votre enfant par école et par classe, et commandez tout en une fois.";
            } elseif (request()->routeIs('shop.product')) {
                $ogSlug = request()->route('slug');
                if ($ogSlug) {
                    $ogProduct = \App\Models\Product::where('slug', $ogSlug)
                        ->select(['id', 'name', 'slug', 'short_description', 'author'])
                        ->with(['images' => fn($q) => $q->orderByDesc('is_primary')->orderBy('position')->limit(1)])
                        ->first();
                    if ($ogProduct) {
                        $ogTitle = $ogProduct->name . ($ogProduct->author ? ' — ' . $ogProduct->author : '') . ' | ' . $siteName;
                        $ogDesc  = $ogProduct->short_description ?: $ogProduct->name;
                        $ogType  = 'product';
                        $ogImg   = $ogProduct->images->first();
                        if ($ogImg) {
                            // Priorité : version og/ JPEG (compatible Facebook/WhatsApp)
                            // Dérivée de medium/uuid.webp → og/uuid.jpg
                            $ogJpegPath = preg_replace('#/medium/(.+)\.webp$#', '/og/$1.jpg', $ogImg->path);
                            if ($ogJpegPath !== $ogImg->path && \Illuminate\Support\Facades\Storage::disk('public')->exists($ogJpegPath)) {
                                $ogImage = asset('storage/' . $ogJpegPath);
                            } else {
                                $ogImage = asset('storage/' . $ogImg->path);
                            }
                        }
                    }
                }
            } elseif (request()->routeIs('shop.category')) {
                $ogSlug = request()->route('slug');
                if ($ogSlug) {
                    $ogCat = \App\Models\Category::where('slug', $ogSlug)
                        ->select(['id', 'name', 'description', 'image'])
                        ->first();
                    if ($ogCat) {
                        $ogTitle = $ogCat->name . ' — ' . $siteName;
                        $ogDesc  = $ogCat->description ?? '';
                        if ($ogCat->image) {
                            $ogImage = asset('storage/' . $ogCat->image);
                        } else {
                            // Pas d'image catégorie → utiliser la photo du 1er produit actif
                            $firstImg = \App\Models\ProductImage::query()
                                ->whereHas('product', fn($q) => $q->where('status', 'active')
                                    ->where('category_id', $ogCat->id))
                                ->where('is_primary', true)
                                ->select(['path'])
                                ->first();
                            if ($firstImg) {
                                $ogJpeg = preg_replace('#/medium/(.+)\.webp$#', '/og/$1.jpg', $firstImg->path);
                                $ogImage = asset('storage/' . (
                                    $ogJpeg !== $firstImg->path && \Illuminate\Support\Facades\Storage::disk('public')->exists($ogJpeg)
                                        ? $ogJpeg
                                        : $firstImg->path
                                ));
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Silently degrade — OG defaults already set above
        }
    @endphp

    @if($siteFavicon)
        <link rel="icon" type="image/png" href="{{ asset('storage/' . $siteFavicon) }}">
    @else
        <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect fill='%232563EB' rx='15' width='100' height='100'/><text x='50%' y='55%' dominant-baseline='middle' text-anchor='middle' font-size='50' fill='white'>{{ substr($siteName, 0, 1) }}</text></svg>">
    @endif

    {{-- Application installable (PWA) --}}
    <link rel="manifest" href="{{ route('manifest') }}">
    <meta name="theme-color" content="{{ \App\Support\ThemeColors::hex(\App\Models\Setting::get('primary_color'), '#2563EB') }}">
    <link rel="apple-touch-icon" href="{{ url('/pwa-icon/180') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ \Illuminate\Support\Str::limit($siteName, 12, '') }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">

    {{-- Titre lu par Google avant le JavaScript ; la page Vue le remplace ensuite (attribut inertia) --}}
    <title inertia>{{ $ogTitle }}</title>
    <link rel="canonical" href="{{ $canonical }}" />
    @if($noIndex)
    <meta name="robots" content="noindex, follow" />
    @endif

    {{-- OG / Social preview tags — lisibles par WhatsApp, Facebook, etc. --}}
    <meta property="og:site_name" content="{{ $siteName }}" />
    <meta property="og:type"      content="{{ $ogType }}" />
    <meta property="og:title"     content="{{ $ogTitle }}" />
    <meta property="og:url"       content="{{ $ogUrl }}" />
    @if($ogDesc)
    <meta property="og:description" content="{{ $ogDesc }}" />
    <meta name="description"        content="{{ $ogDesc }}" />
    @endif
    @if($ogImage)
    <meta property="og:image"        content="{{ $ogImage }}" />
    <meta property="og:image:width"  content="1200" />
    <meta property="og:image:height" content="630" />
    <meta name="twitter:card"        content="summary_large_image" />
    <meta name="twitter:image"       content="{{ $ogImage }}" />
    @endif
    <meta name="twitter:title"       content="{{ $ogTitle }}" />

    {{-- JSON-LD schema.org Product (sku = id produit = content_ids du pixel = id du flux Meta) --}}
    @if(($page['component'] ?? null) === 'Shop/Product' && !empty($page['props']['product']))
        @php
            $ldP = $page['props']['product'];
            $ldDesc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($ldP['description'] ?? '')), ENT_QUOTES, 'UTF-8')))
                ?: trim((string) ($ldP['short_description'] ?? ''))
                ?: $ldP['name'];
            $ldInStock = ((int) ($ldP['stock'] ?? 0)) > 0 || !empty($ldP['allow_backorder']);
            $ldJson = [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $ldP['name'],
                'image' => array_values(array_map(fn ($path) => asset('storage/' . $path), $ldP['images'] ?? [])),
                'description' => mb_substr($ldDesc, 0, 5000),
                'sku' => (string) $ldP['id'],
                'brand' => ['@type' => 'Brand', 'name' => $siteName],
                'offers' => [
                    '@type' => 'Offer',
                    'url' => url('/produit/' . $ldP['slug']),
                    'price' => (string) round((float) $ldP['price']),
                    'priceCurrency' => 'XOF',
                    'availability' => $ldInStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                ],
            ];
            // Livre : Google comprend l'auteur, l'éditeur et l'ISBN
            if (!empty($ldP['author']) || !empty($ldP['isbn'])) {
                $ldJson['@type'] = ['Product', 'Book'];
                if (!empty($ldP['author'])) {
                    $ldJson['author'] = ['@type' => 'Person', 'name' => $ldP['author']];
                }
                if (!empty($ldP['publisher'])) {
                    $ldJson['publisher'] = ['@type' => 'Organization', 'name' => $ldP['publisher']];
                    $ldJson['brand'] = ['@type' => 'Brand', 'name' => $ldP['publisher']];
                }
                if (!empty($ldP['isbn'])) {
                    $ldJson['isbn'] = $ldP['isbn'];
                    $ldJson['gtin13'] = $ldP['isbn'];
                }
            }
        @endphp
        <script type="application/ld+json">{!! json_encode($ldJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif

    {{-- Accueil : la boutique elle-même (fiche locale Google), uniquement avec des infos réelles des paramètres --}}
    @if(($page['component'] ?? null) === 'Home')
        @php
            $ldLogo = \App\Models\Setting::get('logo');
            $ldShop = array_filter([
                '@context' => 'https://schema.org',
                '@type' => \App\Models\Setting::get('book_mode', '0') === '1' ? 'BookStore' : 'Store',
                'name' => $siteName,
                'url' => url('/'),
                'description' => $ogDesc ?: null,
                'logo' => $ldLogo ? asset('storage/' . $ldLogo) : null,
                'image' => $ogImage ?: null,
                'telephone' => \App\Models\Setting::get('contact_phone') ?: null,
                'email' => \App\Models\Setting::get('contact_email') ?: null,
                'address' => ($ldAddr = \App\Models\Setting::get('contact_address'))
                    ? ['@type' => 'PostalAddress', 'streetAddress' => $ldAddr, 'addressCountry' => 'CI']
                    : null,
                'currenciesAccepted' => 'XOF',
                'sameAs' => array_values(array_filter([
                    \App\Models\Setting::get('social_facebook'),
                    \App\Models\Setting::get('social_instagram'),
                    \App\Models\Setting::get('social_tiktok'),
                ])) ?: null,
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => url('/boutique') . '?search={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ]);
        @endphp
        <script type="application/ld+json">{!! json_encode($ldShop, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif

    @routes
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        /* Tailwind v4 : les couleurs du back-office écrasent les variables du thème dans :root.
           Toutes les classes bg-primary-600, text-accent-contrast, etc. lisent ces vars nativement. */
        :root {
@foreach (\App\Support\ThemeColors::cssVariables() as $var => $value)
            {{ $var }}: {{ $value }};
@endforeach
        }
    </style>

    @inertiaHead

    {{-- ── Traceurs : chargés uniquement après accord du visiteur (bandeau cookies) ──
         Cookie « cookie_consent » = {"a":1|0,"m":1|0} — a : mesure d'audience, m : publicité.
         Sans accord, rien n'est chargé ; window.trackPixel existe mais ne fait rien. --}}
    <script>
        window.__trackers = {
            analytics: function () {
                @if($ga4Id)
                if (window.gtag) return;
                var s = document.createElement('script'); s.async = true;
                s.src = 'https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}';
                document.head.appendChild(s);
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { dataLayer.push(arguments); };
                gtag('js', new Date());
                gtag('config', '{{ $ga4Id }}');
                @endif
            },
            marketing: function () {
                @if($metaPixelId)
                if (!window.fbq) {
                    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                    n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
                    n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
                    t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
                    document,'script','https://connect.facebook.net/en_US/fbevents.js');
                    fbq('init', '{{ $metaPixelId }}');
                    fbq('track', 'PageView');
                }
                @endif
                @if($tiktokPixelId)
                if (!window.ttq) {
                    !function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];
                    ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];
                    ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};
                    for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);
                    ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};
                    ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";
                    ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;
                    ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=document.createElement("script");
                    o.type="text/javascript";o.async=!0;o.src=i+"?sdkid="+e+"&lib="+t;
                    var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};
                    ttq.load('{{ $tiktokPixelId }}');ttq.page();}(window,document,'ttq');
                }
                @endif
            },
        };

        // Applique le choix enregistré (appelé ici au chargement, et par le bandeau après un choix)
        window.__applyConsent = function () {
            var m = document.cookie.match(/(?:^|; )cookie_consent=([^;]*)/), c = null;
            try { c = m ? JSON.parse(decodeURIComponent(m[1])) : null; } catch (e) {}
            if (c && c.a) window.__trackers.analytics();
            if (c && c.m) window.__trackers.marketing();
        };
        window.__applyConsent();

        // content_ids = id produit en TEXTE, identique à la colonne id du flux /feed/meta.csv
        window.trackPixel = {
            viewContent: function(p) {
                if (!window.fbq) return;
                fbq('track', 'ViewContent', { content_ids:[String(p.id)], content_name:p.name, content_type:'product', value:Number(p.price), currency:'XOF' });
            },
            addToCart: function(p, qty) {
                if (!window.fbq) return;
                qty = qty || 1;
                fbq('track', 'AddToCart', { content_ids:[String(p.id)], contents:[{ id:String(p.id), quantity:qty, item_price:Number(p.price) }], content_name:p.name, content_type:'product', value:Number(p.price) * qty, currency:'XOF' });
            },
            initiateCheckout: function(total, count, productIds) {
                if (!window.fbq) return;
                var ids = (productIds || []).map(String).filter(function(v, i, a) { return a.indexOf(v) === i; });
                fbq('track', 'InitiateCheckout', { content_ids:ids, content_type:'product', value:Number(total), num_items:count, currency:'XOF' });
            },
            // items : [{ id, quantity, item_price }] — une seule fois par commande (event_id = numéro de commande)
            purchase: function(orderNumber, value, items) {
                if (!window.fbq) return;
                var key = 'px_purchase_' + orderNumber;
                try { if (localStorage.getItem(key)) return; localStorage.setItem(key, '1'); } catch (e) {
                    try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key, '1'); } catch (e2) {}
                }
                items = items || [];
                var contents = items.map(function(i) { return { id:String(i.id), quantity:Number(i.quantity), item_price:Number(i.item_price) }; });
                var numItems = contents.reduce(function(n, c) { return n + c.quantity; }, 0);
                fbq('track', 'Purchase', {
                    content_ids: contents.map(function(c) { return c.id; }).filter(function(v, i, a) { return a.indexOf(v) === i; }),
                    content_type: 'product',
                    contents: contents,
                    value: Number(value),
                    currency: 'XOF',
                    num_items: numItems
                }, { eventID: String(orderNumber) });
            }
        };
    </script>
</head>
<body class="antialiased">
    @inertia
</body>
</html>
