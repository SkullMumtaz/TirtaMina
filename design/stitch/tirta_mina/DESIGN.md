---
name: Tirta Mina
colors:
  surface: '#F2EFE7'
  surface-dim: '#c7dcf8'
  surface-bright: '#F2EFE7'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#eef4ff'
  surface-container: '#e5eeff'
  surface-container-high: '#dbe9ff'
  surface-container-highest: '#d1e4ff'
  on-surface: '#061d32'
  on-surface-variant: '#42474f'
  inverse-surface: '#1e3248'
  inverse-on-surface: '#eaf1ff'
  outline: '#727781'
  outline-variant: '#c2c7d1'
  surface-tint: '#2a6198'
  primary: '#115086'
  on-primary: '#ffffff'
  primary-container: '#3368a0'
  on-primary-container: '#d5e5ff'
  inverse-primary: '#a0c9ff'
  secondary: '#22657f'
  on-secondary: '#ffffff'
  secondary-container: '#a2e0fe'
  on-secondary-container: '#20647e'
  tertiary: '#3d524f'
  on-tertiary: '#ffffff'
  tertiary-container: '#556a67'
  on-tertiary-container: '#d2e9e5'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#d2e4ff'
  primary-fixed-dim: '#a0c9ff'
  on-primary-fixed: '#001c37'
  on-primary-fixed-variant: '#01497f'
  secondary-fixed: '#bee9ff'
  secondary-fixed-dim: '#92cfec'
  on-secondary-fixed: '#001f2a'
  on-secondary-fixed-variant: '#004d64'
  tertiary-fixed: '#d0e7e3'
  tertiary-fixed-dim: '#b4cbc7'
  on-tertiary-fixed: '#0a1f1d'
  on-tertiary-fixed-variant: '#364b48'
  background: '#F2EFE7'
  on-background: '#061d32'
  surface-variant: '#d1e4ff'
typography:
  display-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 3rem
    fontWeight: '700'
    lineHeight: 3.5rem
  headline-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 2rem
    fontWeight: '600'
    lineHeight: 2.5rem
  headline-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 1.5rem
    fontWeight: '600'
    lineHeight: 2rem
  headline-sm:
    fontFamily: Plus Jakarta Sans
    fontSize: 1.25rem
    fontWeight: '600'
    lineHeight: 1.75rem
  body-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 1.125rem
    fontWeight: '400'
    lineHeight: 1.75rem
  body-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 1rem
    fontWeight: '400'
    lineHeight: 1.5rem
  body-sm:
    fontFamily: Plus Jakarta Sans
    fontSize: 0.875rem
    fontWeight: '400'
    lineHeight: 1.25rem
  label-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 0.875rem
    fontWeight: '600'
    lineHeight: 1.25rem
  label-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 0.75rem
    fontWeight: '600'
    lineHeight: 1rem
  label-sm:
    fontFamily: Plus Jakarta Sans
    fontSize: 0.6875rem
    fontWeight: '500'
    lineHeight: 0.875rem
  metric-stat:
    fontFamily: Plus Jakarta Sans
    fontSize: 2.25rem
    fontWeight: '700'
    lineHeight: 2.5rem
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  gutter: 1.25rem
  gutter-desktop: 1.5rem
  margin: 1.5rem
  margin-desktop: 2rem
  space-xs: 0.25rem
  space-sm: 0.5rem
  space-md: 1rem
  space-lg: 1.5rem
  space-xl: 2rem
---

## Brand & Style

This design system delivers an intuitive, calm, and highly dependable monitoring and automated control interface for Indonesian commercial aquaculture operators, pond managers, and biological technicians. The operational reality of fish and shrimp farming requires long shifts observing fluctuating environmental telemetry—water temperature, pH, air temperature and humidity, water level, and automated feeding rates. Consequently, the visual system eliminates cognitive clutter, sensory fatigue, and decorative noise.

The design movement is **Clean Calm Modernism**:
- **Generous Whitespace:** Breathing room surrounds key data metrics and telemetry cards to facilitate immediate incident triage.
- **Organic Coastal Restraint:** A muted oceanic and mineral palette derived from riverine and brackish pond ecosystems replaces harsh industrial neon indicators.
- **Airy Tactility:** Soft, rounded surfaces (12px to 16px corner radii), featherweight translucent borders, and ultra-diffused atmospheric shadows that elevate telemetry panels off the mineral canvas.
- **Predictable Hierarchy:** High-legibility status indicators and calm data visualization lines prioritize operational stability, alerting operators without triggering unnecessary panic.

## Colors

The palette is anchored in mineral waters, coastal silt, and deep maritime ink, calibrated specifically for daylight outdoor pond-side tablets and indoor command room monitors:

- **Primary (`#3368A0`):** Marine Blue. The authoritative operational color used for primary CTAs, active telemetry navigation states, hero metric numbers, actuator toggles, and primary time-series chart strokes.
- **Secondary (`#66A3BF`):** Aqua Mist. Used for secondary telemetry lines (e.g., historical vs. real-time water temperature comparisons), auxiliary icons, inactive slider tracks, and structural focus rings.
- **Tertiary / Soft Surface (`#C8DFDB`):** Pale Lagoon. Used for soft badge/chip fills, contextual sensor pill backgrounds, hover fills, table row selections, and subtle telemetry card tints.
- **Background Canvas (`#F2EFE7`):** Warm Silt. A non-glare, organic limestone tone that reduces eye strain compared to stark clinical white (#FFFFFF), creating a grounded foundation for the aquatic tones.
- **Text & Ink (`#1B2F45`):** Deep Abyssal Navy. Derived from the primary hue, providing sharp WCAG AAA contrast against both `#F2EFE7` and pure white card surfaces while avoiding harsh pure black.

### Operational State Tokens
- **Alert / Danger (`#C94A4A`):** Critical pH or water temperature excursions, low water level interlocks, sensor faults.
- **Warning / Notice (`#E0A030`):** Minor pH or temperature drift, scheduled probe calibration needed.
- **Nominal / Success (`#2E8A74`):** Stable water metrics, nominal water level, automated water circulation nominal. (A muted coastal teal-green harmonious with `#C8DFDB`).

## Typography

The typography leverages **Plus Jakarta Sans** across all text levels. Its geometric foundation combined with subtle organic curves evokes technical precision while remaining warm and modern.

- **Telemetry Readouts (`metric-stat`):** Employs `font-feature-settings: "tnum" 1` (tabular figures) across all sensor values, pH levels, and temperatures to prevent visual jumping during live WebSocket updates.
- **Headlines & Pond Identifiers:** Scaled smoothly with confident semi-bold weights (`600`) to anchor dense dashboard layouts without feeling heavy or industrial.
- **Labels & Micro-telemetry:** High legibility at compact sizes (`label-md` and `label-sm`), retaining open apertures for viewing on rugged outdoor tablet screens in bright sunlight.

## Layout & Spacing

The layout is built upon an adaptive 12-column desktop fluid-grid with responsive containment:

- **Desktop Framework:** A persistent 260px left navigation rail flanked by a fluid 12-column operational canvas. Max content width is constrained to `1600px` to maintain ergonomic reading distances across wide monitoring displays.
- **Rhythm & Padding:** All spacing conforms strictly to an 8px base rhythm. Outer margins on desktop are `2rem` (32px), with `1.5rem` (24px) gutters between telemetry modules.
- **Compact Sensor Grids:** Nested telemetry cards within pond detail views use `space-md` (16px) gaps to pack pH, water temperature, humidity, and water level readouts efficiently while retaining visual separation.
- **Responsive Adaptability:** On screens below 1024px, the 12-column structure reflows into a single or dual-column stacked layout; outer margins compress to `1.5rem`, and the navigation rail collapses into a touch-friendly drawer.

## Elevation & Depth

This design system avoids dark drop-shadows or stark brutalist borders. Visual hierarchy is achieved through **tonal stacking, soft ambient diffusions, and low-contrast borders**:

- **Ground Canvas:** Layer 0 sits at `#F2EFE7`.
- **Card Surfaces (Layer 1):** Pure crisp white (`#FFFFFF`) with a hairline border (`1px solid rgba(102, 163, 191, 0.2)`) and an ultra-soft atmospheric shadow: `box-shadow: 0 4px 20px -2px rgba(27, 47, 69, 0.04), 0 2px 6px -1px rgba(27, 47, 69, 0.02)`.
- **Raised & Interactive Cards (Layer 2 - Hover / Active):** Elevated with a subtle primary hue tint: `box-shadow: 0 10px 25px -4px rgba(51, 104, 160, 0.08), 0 4px 10px -2px rgba(27, 47, 69, 0.03)`.
- **Floating Modals & Flyouts (Layer 3):** `box-shadow: 0 20px 40px -8px rgba(27, 47, 69, 0.12)`.
- **Soft Inset Tonal Depths:** Wells, feeder progress bars, and empty sensor slots utilize a flat `#C8DFDB` fill at 30% to 50% opacity, sinking slightly into the card surface without inner shadows.

## Shapes

The shape hierarchy establishes an organic, friendly, yet controlled industrial feel:

- **Pond & Telemetry Cards:** Default to `1rem` (16px, `rounded-lg`) corner radii, smoothing the perimeter of data-dense screens.
- **Inner Sub-containers & Metric Wells:** Set to `0.75rem` (12px), harmonizing with the parent card boundary.
- **Buttons, Form Inputs, and Dropdowns:** Use `0.5rem` (8px, base roundedness) for structured click targets.
- **Pills, Sensor Badges, & Status Chips:** Fully pill-shaped (`rounded-full`, 9999px) to contrast against rectangular data cards and signal interactive state or quick-glance status.

## Components

### Buttons & Quick Controls
- **Primary Action (e.g., "Run Feeder", "Calibrate"):** Solid `#3368A0` fill, white text, 8px border-radius, font weight `600`. Hover state darkens to `#2A5584` with smooth 150ms ease. Active state scales slightly (0.98).
- **Secondary Action:** Outlined with `1.5px solid #66A3BF`, transparent background, `#1B2F45` text. Hover transitions to a soft `#C8DFDB` (20% opacity) fill.

### Telemetry Cards & Metric Panels
- **Structure:** White `#FFFFFF` card, 16px radius, subtle border `rgba(102, 163, 191, 0.25)`.
- **Header:** Sensor name in `label-md` (`#66A3BF`), right-aligned with a status pill or live connectivity dot.
- **Body:** Large `metric-stat` in `#1B2F45`, adjacent to the physical unit of measurement (`pH`, `°C`, `% RH`, `cm`) in `body-sm` `#66A3BF`.
- **Sparkline / Micro-chart:** Clean 2px stroke using `#3368A0` for standard telemetry or `#E0A030`/`#C94A4A` if a parameter is breaching safety thresholds.

### Status Badges & Chips
- **Nominal State:** Background `#C8DFDB` with `#1B2F45` text and a `#2E8A74` 6px circular pulse dot.
- **Warning State:** Background `rgba(224, 160, 48, 0.15)` with text `#8B5D0E`.
- **Danger State:** Background `rgba(201, 74, 74, 0.15)` with text `#C94A4A`.
- Fully rounded (`rounded-full`), padded `4px 12px`, typography `label-md`.

### Input Fields & Selectors
- **Fields:** Height 40px, rounded 8px. Background is pure white with a 1px border of `#66A3BF` at 40% opacity. Text in `#1B2F45`.
- **Focus State:** 2px ring in `#66A3BF` at 50% opacity, border turns solid `#3368A0`.
- **Dropdowns / Multi-select:** Pill-shaped pond selector tag with `#C8DFDB` background and cross-dismiss icon.

### Checkboxes & Toggle Switches
- **Actuator Toggles:** Custom switch track with 24px height, 44px width. Off state is `#C8DFDB`; active state switches to `#3368A0`. Pure white thumb with subtle depth shadow.
- **Checkboxes:** 18px rounded (4px) box. Checked state is solid `#3368A0` with a white checkmark.

### Domain-Specific Components
- **Pond Water-Column Gauge:** A vertical fluid fill component representing pond depth and stratification layers, tinted using `#C8DFDB` gradating to `#3368A0`.
- **Automated Feeder Schedule Row:** Compact data list item featuring horizontal progress tracks, feed quantity in grams, and timer countdowns formatted with `tabular-nums`.