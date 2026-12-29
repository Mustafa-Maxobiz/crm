export const PAKISTAN_ZONE = 'Asia/Karachi';

export const US_ZONES = Object.freeze({
    'America/New_York': 'Eastern (New York)',
    'America/Chicago': 'Central (Chicago)',
    'America/Denver': 'Mountain (Denver)',
    'America/Los_Angeles': 'Pacific (Los Angeles)',
    'America/Phoenix': 'Arizona (no DST)',
    'America/Anchorage': 'Alaska',
    'Pacific/Honolulu': 'Hawaii (no DST)',
    'America/Boise': 'Mountain (Boise)',
    'America/Detroit': 'Eastern (Detroit)',
    'America/Indiana/Indianapolis': 'Eastern (Indianapolis)',
});

export const DEFAULT_US_ZONE = 'America/New_York';
export const INVALID_SCHEDULE = '__invalid_schedule_time__';
const formatters = new Map();

export function isUsZone(zone) {
    return Object.prototype.hasOwnProperty.call(US_ZONES, zone);
}

function formatter(zone) {
    if (!formatters.has(zone)) {
        formatters.set(zone, new Intl.DateTimeFormat('en-GB', {
            timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
        }));
    }
    return formatters.get(zone);
}

function partsAt(instant, zone) {
    return Object.fromEntries(formatter(zone).formatToParts(instant)
        .filter(part => part.type !== 'literal').map(part => [part.type, part.value]));
}

function asUtc(parts) {
    return Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day),
        Number(parts.hour), Number(parts.minute), Number(parts.second));
}

function parseWall(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/.exec(String(value || '').trim());
    if (!match) return null;
    const [, year, month, day, hour, minute, second = '00'] = match;
    if (Number(year) < 1900 || Number(year) > 9999) return null;
    const parts = { year, month, day, hour, minute, second };
    const instant = asUtc(parts);
    // Reject impossible dates rather than allowing Date.UTC to normalize them.
    if (wallTime(instant, 'UTC') !== canonical(parts)) return null;
    return parts;
}

function canonical(parts) {
    return [parts.year, parts.month, parts.day].join('-') + ' ' + [parts.hour, parts.minute, parts.second].join(':');
}

export function wallTime(instant, zone) {
    return canonical(partsAt(instant, zone));
}

export function inputTime(instant, zone) {
    return wallTime(instant, zone).replace(' ', 'T');
}

/**
 * Return every instant matching the supplied local wall clock. A DST gap has
 * no matches; a fall-back overlap has two. Test offsets on both sides of the
 * date and round-trip each candidate rather than silently guessing an offset.
 */
export function possibleInstants(value, zone) {
    const parts = parseWall(value);
    if (!parts) return [];
    const guess = asUtc(parts);
    const offsets = new Set();
    for (let hours = -36; hours <= 36; hours += 6) {
        const sample = guess + hours * 3600000;
        offsets.add(asUtc(partsAt(sample, zone)) - sample);
    }
    return [...offsets].map(offset => guess - offset)
        .filter(instant => wallTime(instant, zone) === canonical(parts))
        .sort((a, b) => a - b);
}

export function formatSchedule(instant, zone, dayFirst = false) {
    return new Intl.DateTimeFormat(dayFirst ? 'en-GB' : 'en-US', {
        timeZone: zone, month: dayFirst ? '2-digit' : 'short', day: '2-digit', year: 'numeric',
        hour: 'numeric', minute: '2-digit', second: '2-digit',
        hour12: true, timeZoneName: 'short',
    }).format(instant);
}

/** Format the already-resolved instant for the two scheduling preview cards. */
export function formatScheduleCard(instant, zone) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', {
        timeZone: zone, day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit', hour12: true, timeZoneName: 'short',
    }).formatToParts(instant).filter(part => part.type !== 'literal')
        .map(part => [part.type, part.value]));
    // Derive the offset from the actual instant, including DST, not today's offset.
    const offsetMinutes = Math.round((asUtc(partsAt(instant, zone)) - instant) / 60000);
    const absolute = Math.abs(offsetMinutes);
    const offset = 'UTC' + (offsetMinutes < 0 ? '−' : '+')
        + String(Math.floor(absolute / 60)).padStart(2, '0') + ':'
        + String(absolute % 60).padStart(2, '0');
    const pakistan = zone === PAKISTAN_ZONE;
    const region = pakistan ? null : US_ZONES[zone].split(' (')[0];
    const location = pakistan ? null : zone.split('/').pop().replace(/_/g, ' ');

    return {
        zone,
        title: pakistan ? 'Pakistan (PKT)' : 'US ' + region + ' (' + parts.timeZoneName + ')',
        time: parts.hour + ':' + parts.minute + ' ' + parts.dayPeriod,
        date: parts.day + ' ' + parts.month + ' ' + parts.year,
        offset,
        location,
    };
}

export function isCanonicalSchedule(value) {
    return Boolean(parseWall(value)) && String(value).includes(' ') && String(value).length === 19;
}

export function canonicalInstant(value, appZone) {
    const matches = possibleInstants(value, appZone);
    return matches.length === 1 ? matches[0] : null;
}
