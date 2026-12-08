---
name: Athletic Pitch Precision
colors:
  surface: '#f7f9fb'
  surface-dim: '#d8dadc'
  surface-bright: '#f7f9fb'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f2f4f6'
  surface-container: '#eceef0'
  surface-container-high: '#e6e8ea'
  surface-container-highest: '#e0e3e5'
  on-surface: '#191c1e'
  on-surface-variant: '#3c4a42'
  inverse-surface: '#2d3133'
  inverse-on-surface: '#eff1f3'
  outline: '#6c7a71'
  outline-variant: '#bbcabf'
  surface-tint: '#006c49'
  primary: '#006c49'
  on-primary: '#ffffff'
  primary-container: '#10b981'
  on-primary-container: '#00422b'
  inverse-primary: '#4edea3'
  secondary: '#565e74'
  on-secondary: '#ffffff'
  secondary-container: '#dae2fd'
  on-secondary-container: '#5c647a'
  tertiary: '#855300'
  on-tertiary: '#ffffff'
  tertiary-container: '#e29100'
  on-tertiary-container: '#523200'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#6ffbbe'
  primary-fixed-dim: '#4edea3'
  on-primary-fixed: '#002113'
  on-primary-fixed-variant: '#005236'
  secondary-fixed: '#dae2fd'
  secondary-fixed-dim: '#bec6e0'
  on-secondary-fixed: '#131b2e'
  on-secondary-fixed-variant: '#3f465c'
  tertiary-fixed: '#ffddb8'
  tertiary-fixed-dim: '#ffb95f'
  on-tertiary-fixed: '#2a1700'
  on-tertiary-fixed-variant: '#653e00'
  background: '#f7f9fb'
  on-background: '#191c1e'
  surface-variant: '#e0e3e5'
typography:
  display-hero:
    fontFamily: Plus Jakarta Sans
    fontSize: 36px
    fontWeight: '800'
    lineHeight: 44px
    letterSpacing: -0.03em
  display-hero-mobile:
    fontFamily: Plus Jakarta Sans
    fontSize: 28px
    fontWeight: '800'
    lineHeight: 36px
    letterSpacing: -0.02em
  headline-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 24px
    fontWeight: '700'
    lineHeight: 32px
    letterSpacing: -0.02em
  headline-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 20px
    fontWeight: '700'
    lineHeight: 28px
    letterSpacing: -0.015em
  headline-sm:
    fontFamily: Plus Jakarta Sans
    fontSize: 16px
    fontWeight: '600'
    lineHeight: 24px
    letterSpacing: -0.01em
  body-lg:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  body-md:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
  body-md-medium:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '500'
    lineHeight: 20px
  label-caps:
    fontFamily: Plus Jakarta Sans
    fontSize: 11px
    fontWeight: '700'
    lineHeight: 16px
    letterSpacing: 0.06em
  metric-mono:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '600'
    lineHeight: 18px
    letterSpacing: -0.01em
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  gutter: 1rem
  gutter-desktop: 1.5rem
  margin: 1rem
  margin-desktop: 2rem
  space-xs: 0.25rem
  space-sm: 0.5rem
  space-md: 0.75rem
  space-lg: 1rem
  space-xl: 1.5rem
---

## Brand & Style

This design system blends collegiate athletic vigor with high-density utility tech—evoking the visual rigor of performance tracking tools alongside the structured camaraderie of campus sports. Built specifically for UKM Futsal MMTC Yogyakarta (STMM), the aesthetic balances high-contrast sporty confidence with the disciplined functional clarity of automated logistics.

### Target Audience & Personality
- **Audience:** Collegiate athletes, team captains, club managers, and faculty supervisors interacting via mobile WebApp and Telegram.
- **Personality Attributes:** Agile, authoritative, punchy, metric-driven, dependable.
- **Emotional Response:** Inspires promptness, high physical accountability, competitive pride, and seamless operational flow during high-intensity training sessions.

### Design Movement: Athletic Tech Minimal
The visual framework merges modern athletic branding with technical SaaS layout discipline. It avoids skeuomorphic turf textures or generic gamification fluff in favor of crisp boundaries, tabular numeric precision, high-contrast field green accents, and deep navy structural anchors.

## Colors

The palette establishes an immediate link to field operations, match readiness, and operational status validation. 

### Palette Application Rules
- **Pitch Emerald (`#10B981` / Dark `#059669`):** Primary action color, system validation, active field check-ins, and "Hadir" verification badges.
- **STMM Navy (`#0F172A`):** Core structural shade used for primary headers, navigation frames, high-impact buttons, and high-priority cards.
- **Whistle Amber (`#F59E0B`):** System warnings, session timeouts, pending bot syncs, and the "Terlambat" (late) attendance condition.
- **Red Card (`#EF4444`):** Hard validation failures, out-of-boundary GPS notifications (>100m geo-fence radius), penalty flags, and "Tanpa Keterangan" records.
- **Surfaces & Neutral Structure:** Canvas background resides at `#F8FAFC`, card elements utilize pure `#FFFFFF`, and structural definition is maintained via `#E2E8F0`.
- **Text Layers:** Primary text at `#0F172A`, supportive meta descriptions at `#475569`, and tabular metadata/placeholders at `#94A3B8`.

## Typography

Typography pairs the energetic, forward-leaning punch of **Plus Jakarta Sans** for headings and high-visibility status indicators with the rigorous neutral balance of **Inter** for core body copy and metrics.

### Technical & Metric Precision
- **Tabular Figures:** All numeric readouts—including GPS distance calculations (e.g., `42m / 100m`), check-in timestamps (`19:04:12 WIB`), and match stats—must strictly utilize `font-feature-settings: "tnum" 1` in Inter to avoid visual layout shifts during real-time GPS polling.
- **Hierarchy Rules:** Use `label-caps` in uppercase styling with positive tracking for operational subheaders (e.g., `GEO-FENCE STATUS`, `SESI LATIHAN`).

## Layout & Spacing

The layout is built mobile-first, targeting smooth Telegram WebApp embed viewports as well as standalone desktop screens for admin reporting.

### Grid & Layout Geometry
- **Mobile (< 640px):** Single-column layout anchored with a dynamic top status bar and a persistent bottom action sheet. Canvas margin defaults to `margin` (`1rem`) to maximize card real estate.
- **Desktop (>= 1024px):** 12-column layout max-capped at 1120px width to retain focus and data density, using `gutter-desktop` (`1.5rem`) and `margin-desktop` (`2rem`).
- **Touch Ergonomics:** All primary interactive elements (check-in triggers, bot dispatch buttons, status dropdowns) observe a strict minimum target height of `48px` with clear thumb-reach zoning in bottom-screen quadrants.

## Elevation & Depth

Visual separation relies on crisp structural lines paired with low-diffused, ambient depth rather than heavy cast shadows, preserving high contrast in outdoor sunlight conditions on the pitch.

### Depth Hierarchy
- **Canvas Base:** Flat `#F8FAFC` foundation.
- **Card Surfaces:** `#FFFFFF` surrounded by a `1px` border of `#E2E8F0`. 
- **Resting Elevation:** Subtle utility shadow (`0 1px 3px rgba(15, 23, 42, 0.05), 0 1px 2px rgba(15, 23, 42, 0.03)`).
- **Floating Status Bar & Modals:** Elevated status using `#0F172A` drop-shadow (`0 10px 15px -3px rgba(15, 23, 42, 0.08), 0 4px 6px -4px rgba(15, 23, 42, 0.04)`).
- **State Emphasizers:** No blur effects on active action buttons; use solid border transitions to primary accents instead.

## Shapes

The design system employs cohesive rounded styling (Level 2: `0.5rem` base, with larger structural surfaces stepping up to `1rem` and `1.5rem`), balanced by strict, full-pill contours for status tags.

### Shape Assignment Rules
- **Panels, Cards, and Containers:** Standard card surface uses `12px` (equivalent to standard `rounded-lg`/`rounded-xl` depending on density).
- **Form Controls & Action Buttons:** Radiused at `8px` (`0.5rem`) for a clean, sturdy feel.
- **Status Indicators & Distance Badges:** Full pill geometry (`rounded-full` / `9999px`) to immediately convey classification states (Hadir, Izin, Terlambat, Alpha).

## Components

### 1. Buttons
- **Primary Athletic Action:** Background `#10B981`, text `#FFFFFF`, font weight `600`, height `48px`, shape `8px`. Active state shifts to `#059669`.
- **Secondary / Admin Action:** Background `#0F172A`, text `#FFFFFF`, height `48px`. Active state transitions to `#1E293B`.
- **Outline / Ghost:** Background `transparent`, border `1px solid #E2E8F0`, text `#0F172A`.

### 2. Status Chips & Attendance Badges
All status chips use a full pill radius, `12px` typography in bold/semi-bold, and paired light/dark tinting:
- **Hadir (Present):** Background `#ECFDF5`, text `#065F46`, border `1px solid #A7F3D0`. Accompanied by a solid `#10B981` leading dot.
- **Terlambat (Late):** Background `#FFFBEB`, text `#92400E`, border `1px solid #FDE68A`. Accompanied by a `#F59E0B` leading dot.
- **Izin / Sakit (Excused):** Background `#F1F5F9`, text `#334155`, border `1px solid #CBD5E1`.
- **Tanpa Keterangan / Alpha:** Background `#FEF2F2`, text `#991B1B`, border `1px solid #FECACA`.

### 3. Haversine GPS Distance Indicators
Specialized live badge displaying proximity to GOR/pitch coordinates:
- **In Bounds (≤100m):** Background `#F0FDF4`, border `1px solid #86EFAC`, text `#166534`. Displays pin icon with string: `Within Pitch Radius (38m)`.
- **Out of Bounds (>100m):** Background `#FEF2F2`, border `1px solid #FCA5A5`, text `#991B1B`. Displays alert icon with string: `Outside Zone (142m away)`.

### 4. Cards
Constructed on `#FFFFFF` with `1px solid #E2E8F0`, a `12px` corner radius, and `1rem` internal padding. Group header and metric rows with horizontal hairline dividers (`#F1F5F9`).

### 5. Input Fields
Height `48px`, background `#FFFFFF`, border `1px solid #CBD5E1`, text `#0F172A`, placeholder `#94A3B8`. On focus: border shifts to `#10B981` with an ambient glow of `0 0 0 3px rgba(16, 185, 129, 0.15)`.

### 6. Check-in Timestamp & Member Row
Compact list item for live Telegram/Web sync:
- Displays player avatar/initial badge (`36px` circle in `#0F172A` with white lettering).
- Player name and student ID (NIM) stacked in primary and secondary typography.
- Trailing column displays monospace timestamp paired with the corresponding attendance pill.