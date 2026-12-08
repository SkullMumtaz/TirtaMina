const WIB_TZ = 'Asia/Jakarta';

const dateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: WIB_TZ,
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
});

const timeFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: WIB_TZ,
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
});

const dayTimeFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: WIB_TZ,
  day: 'numeric',
  month: 'short',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
});

const wibDateKeyFormatter = new Intl.DateTimeFormat('en-CA', {
  timeZone: WIB_TZ,
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
});

const wibShortDateFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: WIB_TZ,
  day: 'numeric',
  month: 'short',
  year: 'numeric',
});

const wibLongDateFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: WIB_TZ,
  weekday: 'long',
  day: 'numeric',
  month: 'short',
  year: 'numeric',
});

function parseDate(input) {
  if (!input) return null;
  const date = input instanceof Date ? input : new Date(input);
  return Number.isNaN(date.getTime()) ? null : date;
}

export function formatWibDateTime(input) {
  const date = parseDate(input);
  if (!date) return '—';
  return `${dateTimeFormatter.format(date).replace('.', ':')} WIB`;
}

export function formatWibTime(input) {
  const date = parseDate(input);
  if (!date) return '—';
  return `${timeFormatter.format(date).replace('.', ':')} WIB`;
}

export function formatChartLabel(input, range = '24h') {
  const date = parseDate(input);
  if (!date) return '';
  if (range === '7d') {
    return dayTimeFormatter.format(date).replace('.', ':');
  }
  return timeFormatter.format(date).replace('.', ':');
}

export function formatRelativeTime(input) {
  const date = parseDate(input);
  if (!date) return '—';
  const diffSec = Math.floor((Date.now() - date.getTime()) / 1000);
  if (diffSec < 45) return 'Baru saja';
  const diffMin = Math.floor(diffSec / 60);
  if (diffMin < 60) return `${diffMin} menit lalu`;
  const diffHour = Math.floor(diffMin / 60);
  if (diffHour < 24) return `${diffHour} jam lalu`;
  const diffDay = Math.floor(diffHour / 24);
  return `${diffDay} hari lalu`;
}

export function formatMetricValue(value, decimals = 1) {
  if (value === null || value === undefined || value === '') return '—';
  const num = Number(value);
  if (!Number.isFinite(num)) return '—';
  return num.toFixed(decimals);
}

export function formatIdealRange(threshold, unit = '', decimals = 1) {
  if (!threshold) return 'Rentang ideal belum diatur';
  const hasMin = threshold.ideal_min !== null && threshold.ideal_min !== undefined;
  const hasMax = threshold.ideal_max !== null && threshold.ideal_max !== undefined;
  const suffix = unit ? ` ${unit}` : '';
  if (hasMin && hasMax) {
    return `Rentang ideal: ${Number(threshold.ideal_min).toFixed(decimals)} – ${Number(threshold.ideal_max).toFixed(decimals)}${suffix}`;
  }
  if (hasMin) {
    return `Minimal ideal: ${Number(threshold.ideal_min).toFixed(decimals)}${suffix}`;
  }
  if (hasMax) {
    return `Maksimal ideal: ${Number(threshold.ideal_max).toFixed(decimals)}${suffix}`;
  }
  return 'Rentang ideal belum diatur';
}

export function getWibDateKey(input = new Date()) {
  const date = parseDate(input);
  if (!date) return '';
  return wibDateKeyFormatter.format(date);
}

export function formatWibDayGroup(input) {
  const date = parseDate(input);
  if (!date) return { key: 'unknown', label: 'Lainnya', dateLabel: '' };

  const key = wibDateKeyFormatter.format(date);
  const now = new Date();
  const todayKey = wibDateKeyFormatter.format(now);
  const yesterdayKey = wibDateKeyFormatter.format(new Date(now.getTime() - 86400000));
  const shortDate = wibShortDateFormatter.format(date);

  if (key === todayKey) {
    return { key, label: 'Hari Ini', dateLabel: shortDate };
  }
  if (key === yesterdayKey) {
    return { key, label: 'Kemarin', dateLabel: shortDate };
  }
  return { key, label: wibLongDateFormatter.format(date), dateLabel: '' };
}

export function useFormat() {
  return {
    formatWibDateTime,
    formatWibTime,
    formatChartLabel,
    formatRelativeTime,
    formatMetricValue,
    formatIdealRange,
    getWibDateKey,
    formatWibDayGroup,
  };
}
