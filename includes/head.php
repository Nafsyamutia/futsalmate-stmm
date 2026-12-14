<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'FutsalMate STMM — Admin Console';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle) ?> | FutsalMate STMM</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script id="tailwind-config">
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            "on-primary": "#ffffff",
            "surface-variant": "#e2e8f0",
            "surface-dim": "#cbd5e1",
            "error-container": "#fee2e2",
            "on-surface": "#0f172a",
            "background": "#f1f5f9",
            "on-error-container": "#991b1b",
            "on-background": "#0f172a",
            "primary-fixed": "#dbeafe",
            "inverse-primary": "#38bdf8",
            "on-primary-fixed-variant": "#1e3a8a",
            "surface-container-lowest": "#ffffff",
            "surface": "#f8fafc",
            "on-tertiary-fixed-variant": "#78350f",
            "error": "#dc2626",
            "on-tertiary": "#ffffff",
            "tertiary-fixed-dim": "#fbbf24",
            "inverse-surface": "#0f172a",
            "on-secondary": "#ffffff",
            "on-primary-fixed": "#0f172a",
            "surface-tint": "#1d4ed8",
            "on-error": "#ffffff",
            "on-secondary-container": "#334155",
            "on-primary-container": "#1e3a8a",
            "surface-container": "#e2e8f0",
            "primary": "#1d4ed8",
            "secondary-fixed": "#e0f2fe",
            "outline": "#64748b",
            "inverse-on-surface": "#f8fafc",
            "secondary": "#334155",
            "surface-container-low": "#f1f5f9",
            "primary-fixed-dim": "#93c5fd",
            "surface-bright": "#ffffff",
            "outline-variant": "#cbd5e1",
            "on-secondary-fixed-variant": "#1e293b",
            "on-secondary-fixed": "#0f172a",
            "on-tertiary-fixed": "#451a03",
            "surface-container-high": "#e2e8f0",
            "primary-container": "#dbeafe",
            "secondary-fixed-dim": "#bae6fd",
            "tertiary": "#d97706",
            "tertiary-container": "#fef3c7",
            "secondary-container": "#e0f2fe",
            "on-tertiary-container": "#92400e",
            "tertiary-fixed": "#fde68a",
            "surface-container-highest": "#cbd5e1",
            "on-surface-variant": "#334155"
          },
          borderRadius: {
            DEFAULT: "0.25rem",
            lg: "0.5rem",
            xl: "0.75rem",
            full: "9999px"
          },
          spacing: {
            "gutter-desktop": "1.5rem",
            "space-xl": "1.5rem",
            "space-md": "0.75rem",
            "margin-desktop": "2rem",
            "space-sm": "0.5rem",
            gutter: "1rem",
            "space-xs": "0.25rem",
            margin: "1rem",
            "space-lg": "1rem"
          },
          fontFamily: {
            "body-lg": ["Inter", "sans-serif"],
            "headline-lg": ["Plus Jakarta Sans", "sans-serif"],
            "metric-mono": ["Inter", "sans-serif"],
            "headline-sm": ["Plus Jakarta Sans", "sans-serif"],
            "display-hero": ["Plus Jakarta Sans", "sans-serif"],
            "label-caps": ["Plus Jakarta Sans", "sans-serif"],
            "body-md": ["Inter", "sans-serif"],
            "display-hero-mobile": ["Plus Jakarta Sans", "sans-serif"],
            "headline-md": ["Plus Jakarta Sans", "sans-serif"],
            "body-md-medium": ["Inter", "sans-serif"]
          },
          fontSize: {
            "body-lg": ["16px", { lineHeight: "24px", fontWeight: "400" }],
            "headline-lg": ["24px", { lineHeight: "32px", letterSpacing: "-0.02em", fontWeight: "700" }],
            "metric-mono": ["13px", { lineHeight: "18px", letterSpacing: "-0.01em", fontWeight: "600" }],
            "headline-sm": ["16px", { lineHeight: "24px", letterSpacing: "-0.01em", fontWeight: "600" }],
            "display-hero": ["36px", { lineHeight: "44px", letterSpacing: "-0.03em", fontWeight: "800" }],
            "label-caps": ["11px", { lineHeight: "16px", letterSpacing: "0.06em", fontWeight: "700" }],
            "body-md": ["14px", { lineHeight: "20px", fontWeight: "400" }],
            "display-hero-mobile": ["28px", { lineHeight: "36px", letterSpacing: "-0.02em", fontWeight: "800" }],
            "headline-md": ["20px", { lineHeight: "28px", letterSpacing: "-0.015em", fontWeight: "700" }],
            "body-md-medium": ["14px", { lineHeight: "20px", fontWeight: "500" }]
          }
        }
      }
    };
  </script>
  <link rel="stylesheet" href="assets/css/app.css?v=<?= time() ?>" />
<?php if (!empty($useInteractiveMap)): ?>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<?php if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY !== '' && defined('GOOGLE_MAPS_JS_ENABLED') && GOOGLE_MAPS_JS_ENABLED): ?>
  <script>
    window.FUTSAL_GMAPS_API_KEY = <?= json_encode(GOOGLE_MAPS_API_KEY) ?>;
    window.__gmapsAuthFailed = false;
    window.__gmapsApiReady = false;
    window.gm_authFailure = function () {
      window.__gmapsAuthFailed = true;
      if (typeof window.onGoogleMapsAuthFallback === 'function') {
        window.onGoogleMapsAuthFallback();
      }
    };
    window.onGoogleMapsApiReady = function () {
      window.__gmapsApiReady = true;
      if (!window.__gmapsAuthFailed && typeof window.onGoogleMapsLoaded === 'function') {
        window.onGoogleMapsLoaded();
      }
    };
  </script>
  <script async defer src="https://maps.googleapis.com/maps/api/js?key=<?= urlencode(GOOGLE_MAPS_API_KEY) ?>&libraries=places&callback=onGoogleMapsApiReady"></script>
<?php endif; ?>
<?php endif; ?>
</head>
<body class="bg-surface font-body-md text-on-surface antialiased">
