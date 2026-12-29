import test from 'node:test';
import assert from 'node:assert/strict';
import { PAKISTAN_ZONE, possibleInstants, wallTime, canonicalInstant, isCanonicalSchedule, formatSchedule, formatScheduleCard, US_ZONES } from '../src/Resources/assets/js/scheduling/timezones.js';

const eastern = 'America/New_York';
function convert(value, from, to) {
    const matches = possibleInstants(value, from);
    assert.equal(matches.length, 1);
    return wallTime(matches[0], to);
}

test('Eastern winter and summer conversions use the scheduled date', () => {
    assert.equal(convert('2027-01-15T09:30', eastern, PAKISTAN_ZONE), '2027-01-15 19:30:00');
    assert.equal(convert('2027-07-15T09:30', eastern, PAKISTAN_ZONE), '2027-07-15 18:30:00');
    assert.equal(convert('2027-07-15T18:30', PAKISTAN_ZONE, eastern), '2027-07-15 09:30:00');
});

test('Pacific conversion shows the correct previous calendar day', () => {
    assert.equal(convert('2027-01-15T05:30', PAKISTAN_ZONE, 'America/Los_Angeles'), '2027-01-14 16:30:00');
});

test('Arizona and Hawaii remain on fixed offsets in summer', () => {
    assert.equal(convert('2027-07-15T09:30', 'America/Phoenix', PAKISTAN_ZONE), '2027-07-15 21:30:00');
    assert.equal(convert('2027-07-15T09:30', 'Pacific/Honolulu', PAKISTAN_ZONE), '2027-07-16 00:30:00');
});

test('DST spring gap is not silently normalized', () => {
    assert.deepEqual(possibleInstants('2026-03-08T02:30', eastern), []);
});

test('DST fall overlap offers both valid distinct instants', () => {
    const instants = possibleInstants('2026-11-01T01:30', eastern);
    assert.equal(instants.length, 2);
    assert.deepEqual(instants.map(instant => wallTime(instant, PAKISTAN_ZONE)), ['2026-11-01 10:30:00','2026-11-01 11:30:00']);
    assert.notEqual(formatSchedule(instants[0], eastern), formatSchedule(instants[1], eastern));
});

test('Invalid calendar dates and malformed schedules are rejected', () => {
    for (const value of ['2027-02-29T12:00','2027-01-01T24:00','2027-13-01T09:00','__invalid_schedule_time__','2027-01-01T09:00Z']) {
        assert.deepEqual(possibleInstants(value, eastern), []);
        assert.equal(isCanonicalSchedule(value), false);
    }
});

test('Canonical storage and switching preserve seconds and instant', () => {
    const canonical = '2027-07-15 18:30:42';
    assert.equal(isCanonicalSchedule(canonical), true);
    const instant = canonicalInstant(canonical, PAKISTAN_ZONE);
    const us = wallTime(instant, eastern);
    assert.equal(us, '2027-07-15 09:30:42');
    assert.equal(canonicalInstant(us, eastern), instant);
    assert.equal(wallTime(instant, PAKISTAN_ZONE), canonical);
});


test('Day-first dual-time previews retain each zone and use numeric dates', () => {
    const instant = possibleInstants('2027-01-24T14:15', 'America/New_York')[0];
    assert.match(formatSchedule(instant, 'America/New_York', true), /^24\/01\/2027/);
    assert.match(formatSchedule(instant, PAKISTAN_ZONE, true), /^25\/01\/2027/);
    assert.match(formatSchedule(instant, 'America/New_York'), /^Jan 24, 2027/);
});

test('Dual preview cards reproduce the requested winter display', () => {
    const instant = possibleInstants('2026-12-29T13:00', PAKISTAN_ZONE)[0];
    assert.deepEqual(formatScheduleCard(instant, PAKISTAN_ZONE), {
        zone: PAKISTAN_ZONE, title: 'Pakistan (PKT)', time: '01:00 PM',
        date: '29 Dec 2026', offset: 'UTC+05:00', location: null,
    });
    assert.deepEqual(formatScheduleCard(instant, eastern), {
        zone: eastern, title: 'US Eastern (EST)', time: '03:00 AM',
        date: '29 Dec 2026', offset: 'UTC−05:00', location: 'New York',
    });
});

test('Cards show the scheduled date offset, daylight saving, and day rollover', () => {
    const instant = possibleInstants('2027-07-15T05:30', PAKISTAN_ZONE)[0];
    const card = formatScheduleCard(instant, eastern);
    assert.equal(card.title, 'US Eastern (EDT)');
    assert.equal(card.time, '08:30 PM');
    assert.equal(card.date, '14 Jul 2027');
    assert.equal(card.offset, 'UTC−04:00');
    const pacific = formatScheduleCard(instant, 'America/Los_Angeles');
    assert.equal(pacific.title, 'US Pacific (PDT)');
    assert.equal(pacific.offset, 'UTC−07:00');
    assert.equal(formatScheduleCard(instant, 'America/Phoenix').offset, 'UTC−07:00');
    assert.equal(formatScheduleCard(instant, 'Pacific/Honolulu').offset, 'UTC−10:00');
});

test('Every supported US zone produces a complete time card', () => {
    const instant = possibleInstants('2027-01-15T13:00', PAKISTAN_ZONE)[0];
    for (const zone of Object.keys(US_ZONES)) {
        const card = formatScheduleCard(instant, zone);
        assert.equal(card.zone, zone);
        assert.match(card.title, /^US /);
        assert.match(card.time, /^\d{2}:\d{2} [AP]M$/);
        assert.match(card.offset, /^UTC[+−]\d{2}:\d{2}$/);
        assert.ok(card.location);
    }
});
