/**
 * Read design-token CSS custom properties from :root for Canvas / Chart.js rendering.
 */
function readCssVar(name) {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return '';
  }
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

export function withAlpha(color, alpha) {
  if (!color) return '';
  const hex = color.replace('#', '').trim();

  if (/^[0-9a-fA-F]{3}$/.test(hex)) {
    const r = parseInt(hex[0] + hex[0], 16);
    const g = parseInt(hex[1] + hex[1], 16);
    const b = parseInt(hex[2] + hex[2], 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
  }

  if (/^[0-9a-fA-F]{6}$/.test(hex)) {
    const r = parseInt(hex.slice(0, 2), 16);
    const g = parseInt(hex.slice(2, 4), 16);
    const b = parseInt(hex.slice(4, 6), 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
  }

  return color;
}

export function getTrendChartColors() {
  const primary = readCssVar('--tm-primary');
  const primaryContainer = readCssVar('--tm-primary-container');
  const secondary = readCssVar('--tm-secondary');
  const secondaryContainer = readCssVar('--tm-secondary-container');
  const secondaryFixed = readCssVar('--tm-secondary-fixed');
  const surfaceLowest = readCssVar('--tm-surface-container-lowest');
  const inverseSurface = readCssVar('--tm-inverse-surface');
  const inverseOnSurface = readCssVar('--tm-inverse-on-surface');
  const onSurfaceVariant = readCssVar('--tm-on-surface-variant');
  const outlineVariant = readCssVar('--tm-outline-variant');

  return {
    phLine: primary,
    phFillTop: withAlpha(primaryContainer, 0.22),
    phFillBottom: withAlpha(primaryContainer, 0),
    phFillFallback: withAlpha(primaryContainer, 0.12),
    tempLine: secondary,
    pointBg: surfaceLowest,
    bandTop: withAlpha(secondaryFixed, 0.38),
    bandBottom: withAlpha(secondaryContainer, 0.16),
    bandBorder: withAlpha(secondary, 0.35),
    bandLabel: secondary,
    tooltipBg: inverseSurface,
    tooltipTitle: inverseOnSurface,
    tooltipBody: surfaceLowest,
    xTick: onSurfaceVariant,
    yGrid: withAlpha(outlineVariant, 0.35),
    yTick: primary,
    y1Tick: secondary,
  };
}

export function getHistoryChartColors() {
  const base = getTrendChartColors();
  const primaryContainer = readCssVar('--tm-primary-container');
  const nominal = readCssVar('--tm-nominal');
  const warning = readCssVar('--tm-warning');
  const outline = readCssVar('--tm-outline');

  return {
    ...base,
    series: {
      ph: base.phLine,
      water_temp_c: base.tempLine,
      air_temp_c: warning,
      humidity_pct: nominal,
      water_level_cm: primaryContainer || outline,
    },
  };
}
