/*
 * Persian (Jalali / Shamsi) calendar for the point of sale UI.
 *
 *  - window.Jalali: conversion, formatting and parsing with PHP date() format strings
 *  - $.fn.jalaliDatePicker: single date / date-time picker
 *  - $.fn.jalaliRangePicker: date range picker with presets
 *  - When window.OSPOS_CALENDAR.calendar === 'jalali', $.fn.datetimepicker is
 *    replaced by the Jalali picker so existing views keep working unchanged.
 *
 * The values written into inputs follow the shop's date format in the Jalali
 * calendar; the server converts them back to Gregorian before saving.
 *
 * The conversion algorithm is a port of jalaali-js (MIT licence,
 * https://github.com/jalaali/jalaali-js).
 */
(function (window, $) {
    'use strict';

    const settings = Object.assign({
        calendar: 'gregorian',
        dateformat: 'Y/m/d',
        timeformat: 'H:i:s',
        persian: true,
        firstDay: 6,
        labels: {}
    }, window.OSPOS_CALENDAR || {});

    const labels = Object.assign({
        today: 'امروز',
        apply: 'اعمال',
        cancel: 'انصراف',
        ok: 'تأیید',
        from: 'از',
        to: 'تا',
        custom: 'بازه دلخواه',
        time: 'ساعت'
    }, settings.labels);

    // ------------------------------------------------------------------
    // Conversion
    // ------------------------------------------------------------------
    const BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];

    const div = (a, b) => ~~(a / b);
    const mod = (a, b) => a - ~~(a / b) * b;

    function jalCal(jy) {
        const gy = jy + 621;
        let leapJ = -14;
        let jp = BREAKS[0];
        let jump = 0;

        if (jy < jp || jy >= BREAKS[BREAKS.length - 1]) {
            throw new Error('Invalid Jalali year ' + jy);
        }

        for (let i = 1; i < BREAKS.length; i += 1) {
            const jm = BREAKS[i];
            jump = jm - jp;
            if (jy < jm) {
                break;
            }
            leapJ = leapJ + div(jump, 33) * 8 + div(mod(jump, 33), 4);
            jp = jm;
        }

        let n = jy - jp;
        leapJ = leapJ + div(n, 33) * 8 + div(mod(n, 33) + 3, 4);
        if (mod(jump, 33) === 4 && jump - n === 4) {
            leapJ += 1;
        }

        const leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
        const march = 20 + leapJ - leapG;

        if (jump - n < 6) {
            n = n - jump + div(jump + 4, 33) * 33;
        }
        let leap = mod(mod(n + 1, 33) - 1, 4);
        if (leap === -1) {
            leap = 4;
        }

        return { leap: leap, gy: gy, march: march };
    }

    function g2d(gy, gm, gd) {
        let d = div((gy + div(gm - 8, 6) + 100100) * 1461, 4) + div(153 * mod(gm + 9, 12) + 2, 5) + gd - 34840408;
        d = d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;
        return d;
    }

    function d2g(jdn) {
        let j = 4 * jdn + 139361631;
        j = j + div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        const i = div(mod(j, 1461), 4) * 5 + 308;
        const gd = div(mod(i, 153), 5) + 1;
        const gm = mod(div(i, 153), 12) + 1;
        const gy = div(j, 1461) - 100100 + div(8 - gm, 6);
        return [gy, gm, gd];
    }

    function j2d(jy, jm, jd) {
        const r = jalCal(jy);
        return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1;
    }

    function d2j(jdn) {
        const gy = d2g(jdn)[0];
        let jy = gy - 621;
        const r = jalCal(jy);
        const jdn1f = g2d(gy, 3, r.march);
        let k = jdn - jdn1f;

        if (k >= 0) {
            if (k <= 185) {
                return [jy, 1 + div(k, 31), mod(k, 31) + 1];
            }
            k -= 186;
        } else {
            jy -= 1;
            k += 179;
            if (r.leap === 1) {
                k += 1;
            }
        }

        return [jy, 7 + div(k, 30), mod(k, 30) + 1];
    }

    const toJalali = (gy, gm, gd) => d2j(g2d(gy, gm, gd));
    const toGregorian = (jy, jm, jd) => d2g(j2d(jy, jm, jd));
    const isLeap = (jy) => jalCal(jy).leap === 0;
    const monthLength = (jy, jm) => (jm <= 6 ? 31 : (jm <= 11 ? 30 : (isLeap(jy) ? 30 : 29)));

    const MONTHS_FA = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    const MONTHS_LATIN = ['Farvardin', 'Ordibehesht', 'Khordad', 'Tir', 'Mordad', 'Shahrivar', 'Mehr', 'Aban', 'Azar', 'Dey', 'Bahman', 'Esfand'];
    const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    const WEEKDAYS_MIN = ['ی', 'د', 'س', 'چ', 'پ', 'ج', 'ش'];
    const GREGORIAN_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const GREGORIAN_WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    const monthNames = () => (settings.persian ? MONTHS_FA : MONTHS_LATIN);

    const pad = (n) => (n < 10 ? '0' : '') + n;

    function toLatinDigits(value) {
        return String(value)
            .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06F0))
            .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
            .replace(/٫/g, '.')
            .replace(/٬/g, ',');
    }

    function isJalali() {
        return settings.calendar === 'jalali';
    }

    // ------------------------------------------------------------------
    // Formatting and parsing with PHP date() format strings
    // ------------------------------------------------------------------
    function format(date, phpFormat, calendar) {
        const jalali = (calendar || settings.calendar) === 'jalali';
        const hours = date.getHours();
        let year;
        let month;
        let day;

        if (jalali) {
            [year, month, day] = toJalali(date.getFullYear(), date.getMonth() + 1, date.getDate());
        } else {
            year = date.getFullYear();
            month = date.getMonth() + 1;
            day = date.getDate();
        }

        const am = hours < 12;
        const meridiem = settings.persian ? (am ? 'ق.ظ' : 'ب.ظ') : (am ? 'am' : 'pm');
        let output = '';

        for (let i = 0; i < phpFormat.length; i += 1) {
            const c = phpFormat.charAt(i);

            if (c === '\\') {
                i += 1;
                output += phpFormat.charAt(i);
                continue;
            }

            switch (c) {
                case 'd': output += pad(day); break;
                case 'j': output += day; break;
                case 'm': output += pad(month); break;
                case 'n': output += month; break;
                case 'F':
                case 'M': output += jalali ? monthNames()[month - 1] : GREGORIAN_MONTHS[month - 1]; break;
                case 'Y': output += year; break;
                case 'y': output += String(year).slice(-2); break;
                case 'D': output += jalali && settings.persian ? WEEKDAYS_MIN[date.getDay()] : GREGORIAN_WEEKDAYS[date.getDay()].slice(0, 3); break;
                case 'l': output += jalali && settings.persian ? WEEKDAYS[date.getDay()] : GREGORIAN_WEEKDAYS[date.getDay()]; break;
                case 'H': output += pad(hours); break;
                case 'G': output += hours; break;
                case 'h': output += pad(hours % 12 || 12); break;
                case 'g': output += (hours % 12 || 12); break;
                case 'i': output += pad(date.getMinutes()); break;
                case 's': output += pad(date.getSeconds()); break;
                case 'a': output += meridiem; break;
                case 'A': output += settings.persian ? meridiem : meridiem.toUpperCase(); break;
                default: output += c;
            }
        }

        return output;
    }

    function escapeRegex(value) {
        return value.replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&');
    }

    function parse(value, phpFormat, calendar) {
        if (value === undefined || value === null) {
            return null;
        }

        const jalali = (calendar || settings.calendar) === 'jalali';
        const text = toLatinDigits(String(value)).trim();
        const fields = [];
        let regex = '';

        for (let i = 0; i < phpFormat.length; i += 1) {
            const c = phpFormat.charAt(i);

            if (c === '\\') {
                i += 1;
                regex += escapeRegex(phpFormat.charAt(i));
                continue;
            }

            switch (c) {
                case 'd': case 'j': regex += '(\\d{1,2})'; fields.push('day'); break;
                case 'm': case 'n': regex += '(\\d{1,2})'; fields.push('month'); break;
                case 'F': case 'M': regex += '([^\\s\\/\\.\\-,]+)'; fields.push('monthName'); break;
                case 'Y': regex += '(\\d{4})'; fields.push('year'); break;
                case 'y': regex += '(\\d{2})'; fields.push('shortYear'); break;
                case 'H': case 'G': case 'h': case 'g': regex += '(\\d{1,2})'; fields.push('hour'); break;
                case 'i': regex += '(\\d{1,2})'; fields.push('minute'); break;
                case 's': regex += '(\\d{1,2})'; fields.push('second'); break;
                case 'a': case 'A': regex += '(am|pm|AM|PM|ق\\.ظ|ب\\.ظ)'; fields.push('meridiem'); break;
                case 'D': case 'l': regex += '[^\\s,،]+'; break;
                case ' ': regex += '\\s+'; break;
                default: regex += escapeRegex(c);
            }
        }

        const match = new RegExp('^' + regex + '$').exec(text);
        if (!match) {
            return null;
        }

        const parts = {};
        fields.forEach((field, index) => { parts[field] = match[index + 1]; });

        if (parts.monthName) {
            const names = jalali ? monthNames() : GREGORIAN_MONTHS;
            const found = names.findIndex((name) => name.toLowerCase().indexOf(parts.monthName.toLowerCase()) === 0);
            parts.month = found + 1;
        }

        let year = parts.year ? parseInt(parts.year, 10) : null;
        if (parts.shortYear) {
            year = (jalali ? 1400 : 2000) + parseInt(parts.shortYear, 10);
        }

        const month = parseInt(parts.month, 10);
        const day = parseInt(parts.day, 10);
        if (!year || !month || !day || month > 12 || day < 1) {
            return null;
        }

        let hour = parts.hour !== undefined ? parseInt(parts.hour, 10) : 0;
        if (parts.meridiem) {
            const pm = /^(pm|PM|ب\.ظ)$/.test(parts.meridiem);
            hour = (hour % 12) + (pm ? 12 : 0);
        }
        const minute = parts.minute !== undefined ? parseInt(parts.minute, 10) : 0;
        const second = parts.second !== undefined ? parseInt(parts.second, 10) : 0;

        if (jalali) {
            if (day > monthLength(year, month)) {
                return null;
            }
            const g = toGregorian(year, month, day);
            return new Date(g[0], g[1] - 1, g[2], hour, minute, second);
        }

        const date = new Date(year, month - 1, day, hour, minute, second);
        return date.getMonth() === month - 1 ? date : null;
    }

    /** Parses "YYYY-MM-DD[ HH:mm:ss]" (Gregorian, as used by the server and URLs). */
    function parseIso(value) {
        const m = /^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/.exec(String(value || ''));
        if (!m) {
            return null;
        }
        return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0));
    }

    function iso(date, withTime) {
        const d = date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
        return withTime ? d + ' ' + pad(date.getHours()) + ':' + pad(date.getMinutes()) + ':' + pad(date.getSeconds()) : d;
    }

    const sameDay = (a, b) => a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    const startOfDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate());

    function wrapDate(date) {
        if (window.moment) {
            return window.moment(date);
        }
        return {
            toDate: () => date,
            format: (f) => iso(date, /H/.test(f))
        };
    }

    window.Jalali = {
        toJalali: toJalali,
        toGregorian: toGregorian,
        isLeap: isLeap,
        monthLength: monthLength,
        monthNames: monthNames,
        toLatinDigits: toLatinDigits,
        format: format,
        parse: parse,
        parseIso: parseIso,
        iso: iso,
        isJalali: isJalali,
        settings: settings
    };

    if (!$) {
        return;
    }

    // ------------------------------------------------------------------
    // Calendar grid (shared by both pickers)
    // ------------------------------------------------------------------
    function weekdayHeaders() {
        let html = '<tr>';
        for (let i = 0; i < 7; i += 1) {
            const weekday = (settings.firstDay + i) % 7;
            html += '<th' + (weekday === 5 ? ' class="jdp-holiday"' : '') + '>' + WEEKDAYS_MIN[weekday] + '</th>';
        }
        return html + '</tr>';
    }

    function monthGrid(jy, jm, cellClass) {
        const g = toGregorian(jy, jm, 1);
        const first = new Date(g[0], g[1] - 1, g[2]);
        const offset = (first.getDay() - settings.firstDay + 7) % 7;
        const length = monthLength(jy, jm);
        let html = '<table class="jdp-days"><thead>' + weekdayHeaders() + '</thead><tbody><tr>';
        let cell = 0;

        for (; cell < offset; cell += 1) {
            html += '<td class="jdp-empty"></td>';
        }

        for (let day = 1; day <= length; day += 1, cell += 1) {
            if (cell > 0 && cell % 7 === 0) {
                html += '</tr><tr>';
            }
            const date = new Date(first.getFullYear(), first.getMonth(), first.getDate() + day - 1);
            html += '<td class="' + cellClass(date) + '" data-time="' + date.getTime() + '">' + day + '</td>';
        }

        for (; cell % 7 !== 0; cell += 1) {
            html += '<td class="jdp-empty"></td>';
        }

        return html + '</tr></tbody></table>';
    }

    function monthHeader(jy, jm, withSelects) {
        let title;
        if (withSelects) {
            let months = '<select class="jdp-month form-control input-sm">';
            monthNames().forEach((name, index) => {
                months += '<option value="' + (index + 1) + '"' + (index + 1 === jm ? ' selected' : '') + '>' + name + '</option>';
            });
            months += '</select>';
            let years = '<select class="jdp-year form-control input-sm">';
            for (let y = jy - 20; y <= jy + 10; y += 1) {
                years += '<option value="' + y + '"' + (y === jy ? ' selected' : '') + '>' + y + '</option>';
            }
            years += '</select>';
            title = months + years;
        } else {
            title = '<span class="jdp-title">' + monthNames()[jm - 1] + ' ' + jy + '</span>';
        }
        return title;
    }

    function shiftMonth(view, delta) {
        const total = view.jy * 12 + (view.jm - 1) + delta;
        return { jy: Math.floor(total / 12), jm: (total % 12) + 1 };
    }

    function placePopup($popup, $input) {
        // Measure at the page origin so the popup's natural width is not limited by its previous position
        $popup.css({ top: 0, left: 0 });
        const offset = $input.offset();
        const inputWidth = $input.outerWidth();
        const popupWidth = $popup.outerWidth();
        const viewportWidth = $(window).width();
        const rtl = $('html').attr('dir') === 'rtl';
        let left = rtl ? offset.left + inputWidth - popupWidth : offset.left;
        left = Math.max(4, Math.min(left, viewportWidth - popupWidth - 4));
        let top = offset.top + $input.outerHeight() + 2;
        const popupHeight = $popup.outerHeight();
        if (top + popupHeight > $(window).scrollTop() + $(window).height() && offset.top - popupHeight - 2 > $(window).scrollTop()) {
            top = offset.top - popupHeight - 2;
        }
        $popup.css({ top: top, left: left });
    }

    function phpHasTime(phpFormat) {
        return /[HGhgis]/.test(phpFormat.replace(/\\./g, ''));
    }

    // ------------------------------------------------------------------
    // Single date picker
    // ------------------------------------------------------------------
    function DatePicker(input, options) {
        this.$input = $(input);
        this.options = $.extend({
            format: settings.dateformat,
            minDate: null,
            maxDate: null,
            autoclose: true
        }, options);
        this.withTime = phpHasTime(this.options.format);
        this.$popup = $('<div class="jdp-popup" dir="rtl"></div>').hide().appendTo('body');
        this.bind();
    }

    DatePicker.prototype = {
        bind: function () {
            const self = this;
            this.$input.attr('autocomplete', 'off');
            this.$input.on('focus.jdp click.jdp', () => self.show());
            this.$input.on('keydown.jdp', (e) => {
                if (e.key === 'Escape' || e.key === 'Tab') {
                    self.hide();
                }
            });
            this.$popup.on('mousedown', (e) => e.preventDefault());
            this.$popup.on('click', '.jdp-day', function () {
                self.pick(new Date(+$(this).data('time')));
            });
            this.$popup.on('click', '.jdp-prev', () => self.move(-1));
            this.$popup.on('click', '.jdp-next', () => self.move(1));
            this.$popup.on('change', '.jdp-month, .jdp-year', () => {
                self.view = { jy: +self.$popup.find('.jdp-year').val(), jm: +self.$popup.find('.jdp-month').val() };
                self.render();
            });
            this.$popup.on('mousedown', 'select, input', (e) => e.stopPropagation());
            this.$popup.on('click', '.jdp-today', () => self.pick(new Date(), true));
            this.$popup.on('click', '.jdp-ok', () => self.hide());
            this.$popup.on('change input', '.jdp-time input', () => self.updateTime());
            $(document).on('mousedown.jdp', (e) => {
                if (self.$popup.is(':visible') && !$(e.target).closest(self.$popup).length && e.target !== self.$input[0]) {
                    self.hide();
                }
            });
            $(window).on('resize.jdp', () => self.$popup.is(':visible') && placePopup(self.$popup, self.$input));
        },

        current: function () {
            return parse(this.$input.val(), this.options.format, 'jalali');
        },

        show: function () {
            if (this.$input.prop('disabled') || this.$input.prop('readonly')) {
                return;
            }
            $('.jdp-popup').not(this.$popup).hide();
            this.selected = this.current();
            const base = this.selected || new Date();
            const j = toJalali(base.getFullYear(), base.getMonth() + 1, base.getDate());
            this.view = { jy: j[0], jm: j[1] };
            this.render();
            this.$popup.show();
            placePopup(this.$popup, this.$input);
        },

        hide: function () {
            this.$popup.hide();
        },

        move: function (delta) {
            this.view = shiftMonth(this.view, delta);
            this.render();
        },

        allowed: function (date) {
            const min = this.options.minDate;
            const max = this.options.maxDate;
            return !(min && startOfDay(date) < startOfDay(min)) && !(max && startOfDay(date) > startOfDay(max));
        },

        render: function () {
            const self = this;
            const today = new Date();
            const grid = monthGrid(this.view.jy, this.view.jm, (date) => {
                const classes = ['jdp-day'];
                if (sameDay(date, today)) classes.push('jdp-today-cell');
                if (sameDay(date, self.selected)) classes.push('jdp-selected');
                if (date.getDay() === 5) classes.push('jdp-holiday');
                if (!self.allowed(date)) classes.push('jdp-disabled');
                return classes.join(' ');
            });

            let html = '<div class="jdp-head">'
                + '<button type="button" class="jdp-nav jdp-prev" aria-label="prev"><span class="glyphicon glyphicon-chevron-right"></span></button>'
                + '<div class="jdp-selects">' + monthHeader(this.view.jy, this.view.jm, true) + '</div>'
                + '<button type="button" class="jdp-nav jdp-next" aria-label="next"><span class="glyphicon glyphicon-chevron-left"></span></button>'
                + '</div>' + grid;

            if (this.withTime) {
                const time = this.selected || new Date();
                html += '<div class="jdp-time"><span class="jdp-time-label">' + labels.time + '</span>'
                    + '<span class="jdp-time-fields">'
                    + '<input type="number" min="0" max="23" class="jdp-h" value="' + pad(time.getHours()) + '">:'
                    + '<input type="number" min="0" max="59" class="jdp-i" value="' + pad(time.getMinutes()) + '">:'
                    + '<input type="number" min="0" max="59" class="jdp-s" value="' + pad(time.getSeconds()) + '">'
                    + '</span></div>';
            }

            html += '<div class="jdp-foot"><button type="button" class="btn btn-default btn-xs jdp-today">' + labels.today + '</button>';
            if (this.withTime) {
                html += '<button type="button" class="btn btn-primary btn-xs jdp-ok">' + labels.ok + '</button>';
            }
            html += '</div>';

            this.$popup.html(html);
            this.$popup.find('.jdp-disabled').removeClass('jdp-day');
        },

        timeFromInputs: function (date) {
            const $p = this.$popup;
            const clamp = (v, max) => Math.max(0, Math.min(max, parseInt(toLatinDigits(v), 10) || 0));
            date.setHours(clamp($p.find('.jdp-h').val(), 23), clamp($p.find('.jdp-i').val(), 59), clamp($p.find('.jdp-s').val(), 59));
            return date;
        },

        pick: function (date, keepTime) {
            const picked = new Date(date.getTime());
            if (this.withTime && !keepTime) {
                this.timeFromInputs(picked);
            } else if (!this.withTime) {
                picked.setHours(0, 0, 0, 0);
            }
            this.setDate(picked);
            if (!this.withTime && this.options.autoclose) {
                this.hide();
            } else {
                const j = toJalali(picked.getFullYear(), picked.getMonth() + 1, picked.getDate());
                this.view = { jy: j[0], jm: j[1] };
                this.render();
            }
        },

        updateTime: function () {
            const date = this.selected ? new Date(this.selected.getTime()) : new Date();
            this.timeFromInputs(date);
            this.selected = date;
            this.$input.val(format(date, this.options.format, 'jalali')).trigger('change');
        },

        setDate: function (date) {
            this.selected = date;
            this.$input.val(date ? format(date, this.options.format, 'jalali') : '');
            this.$input.trigger('change').trigger({ type: 'changeDate', date: date });
        }
    };

    $.fn.jalaliDatePicker = function (options) {
        return this.each(function () {
            if (!$.data(this, 'jalaliDatePicker')) {
                $.data(this, 'jalaliDatePicker', new DatePicker(this, options));
            }
        });
    };

    // ------------------------------------------------------------------
    // Date range picker
    // ------------------------------------------------------------------
    function RangePicker(input, options, callback) {
        this.$input = $(input);
        this.options = $.extend({
            format: settings.dateformat,
            withTime: false,
            ranges: [],
            minDate: null,
            maxDate: null,
            separator: ' - '
        }, options);
        this.callback = callback || function () {};
        this.format = this.options.withTime ? settings.dateformat + ' ' + settings.timeformat : this.options.format;
        this.startDate = parseIso(this.options.startDate) || startOfDay(new Date());
        this.endDate = parseIso(this.options.endDate) || new Date();
        this.minDate = parseIso(this.options.minDate);
        this.maxDate = parseIso(this.options.maxDate);
        this.$popup = $('<div class="jdp-popup jrp-popup" dir="rtl"></div>').hide().appendTo('body');
        this.chosenLabel = '';
        this.bind();
        this.updateInput();
    }

    RangePicker.prototype = {
        bind: function () {
            const self = this;
            this.$input.attr({ autocomplete: 'off', readonly: true }).addClass('jrp-input');
            this.$input.on('click.jrp focus.jrp', () => self.show());
            this.$popup.on('mousedown', (e) => {
                if (!$(e.target).is('input, select')) {
                    e.preventDefault();
                }
            });
            this.$popup.on('click', '.jrp-range', function () {
                const range = self.options.ranges[+$(this).data('index')];
                self.chosenLabel = range.label;
                self.startDate = parseIso(range.start);
                self.endDate = parseIso(range.end);
                self.apply();
            });
            this.$popup.on('click', '.jrp-custom', () => {
                self.custom = true;
                self.render();
            });
            this.$popup.on('click', '.jdp-day', function () {
                self.pickDay(new Date(+$(this).data('time')));
            });
            this.$popup.on('mouseenter', '.jdp-day', function () {
                self.hover(new Date(+$(this).data('time')));
            });
            this.$popup.on('click', '.jdp-prev', () => self.move(-1));
            this.$popup.on('click', '.jdp-next', () => self.move(1));
            this.$popup.on('click', '.jrp-apply', () => {
                if (!self.pendingEnd) {
                    self.chosenLabel = labels.custom;
                    self.readTimes();
                    self.apply();
                }
            });
            this.$popup.on('click', '.jrp-cancel', () => self.hide());
            $(document).on('mousedown.jrp', (e) => {
                if (self.$popup.is(':visible') && !$(e.target).closest(self.$popup).length && e.target !== self.$input[0]) {
                    self.hide();
                }
            });
            $(window).on('resize.jrp', () => self.$popup.is(':visible') && placePopup(self.$popup, self.$input));
        },

        show: function () {
            $('.jdp-popup').not(this.$popup).hide();
            this.draftStart = new Date(this.startDate.getTime());
            this.draftEnd = new Date(this.endDate.getTime());
            this.pendingEnd = false;
            const j = toJalali(this.endDate.getFullYear(), this.endDate.getMonth() + 1, this.endDate.getDate());
            this.view = shiftMonth({ jy: j[0], jm: j[1] }, -1);
            this.custom = this.custom || false;
            this.render();
            this.$popup.show();
            placePopup(this.$popup, this.$input);
        },

        hide: function () {
            this.$popup.hide();
            this.custom = false;
        },

        move: function (delta) {
            this.view = shiftMonth(this.view, delta);
            this.render();
        },

        allowed: function (date) {
            return !(this.minDate && startOfDay(date) < startOfDay(this.minDate)) && !(this.maxDate && startOfDay(date) > startOfDay(this.maxDate));
        },

        cellClass: function (date, hoverEnd) {
            const classes = ['jdp-day'];
            const start = startOfDay(this.draftStart);
            const end = startOfDay(hoverEnd || this.draftEnd);
            const day = startOfDay(date);
            if (sameDay(date, new Date())) classes.push('jdp-today-cell');
            if (date.getDay() === 5) classes.push('jdp-holiday');
            if (sameDay(day, start)) classes.push('jdp-selected jrp-start');
            if (sameDay(day, end) && (!this.pendingEnd || hoverEnd)) classes.push('jdp-selected jrp-end');
            if (day > start && day < end && (!this.pendingEnd || hoverEnd)) classes.push('jrp-in-range');
            if (!this.allowed(date)) classes.push('jdp-disabled');
            return classes.join(' ');
        },

        render: function (hoverEnd) {
            const self = this;
            let html = '<div class="jrp-body">';
            html += '<ul class="jrp-ranges">';
            this.options.ranges.forEach((range, index) => {
                const active = !this.custom && range.label === this.chosenLabel ? ' active' : '';
                html += '<li class="jrp-range' + active + '" data-index="' + index + '">' + range.label + '</li>';
            });
            html += '<li class="jrp-custom' + (this.custom ? ' active' : '') + '">' + labels.custom + '</li></ul>';

            if (this.custom) {
                const second = shiftMonth(this.view, 1);
                html += '<div class="jrp-calendars">';
                [this.view, second].forEach((view, index) => {
                    html += '<div class="jrp-calendar"><div class="jdp-head">'
                        + (index === 0 ? '<button type="button" class="jdp-nav jdp-prev"><span class="glyphicon glyphicon-chevron-right"></span></button>' : '<span class="jdp-nav"></span>')
                        + monthHeader(view.jy, view.jm, false)
                        + (index === 1 ? '<button type="button" class="jdp-nav jdp-next"><span class="glyphicon glyphicon-chevron-left"></span></button>' : '<span class="jdp-nav"></span>')
                        + '</div>' + monthGrid(view.jy, view.jm, (date) => self.cellClass(date, hoverEnd)) + '</div>';
                });
                html += '</div>';
                html += '<div class="jrp-foot">'
                    + '<span class="jrp-summary">' + labels.from + ' <b>' + format(this.draftStart, settings.dateformat, 'jalali') + '</b> '
                    + labels.to + ' <b>' + (this.pendingEnd ? '…' : format(this.draftEnd, settings.dateformat, 'jalali')) + '</b></span>';
                if (this.options.withTime) {
                    html += '<span class="jrp-times">'
                        + '<input type="time" step="1" class="form-control input-sm jrp-start-time" value="' + pad(this.draftStart.getHours()) + ':' + pad(this.draftStart.getMinutes()) + ':' + pad(this.draftStart.getSeconds()) + '">'
                        + '<input type="time" step="1" class="form-control input-sm jrp-end-time" value="' + pad(this.draftEnd.getHours()) + ':' + pad(this.draftEnd.getMinutes()) + ':' + pad(this.draftEnd.getSeconds()) + '">'
                        + '</span>';
                }
                html += '<button type="button" class="btn btn-primary btn-sm jrp-apply"' + (this.pendingEnd ? ' disabled' : '') + '>' + labels.apply + '</button>'
                    + '<button type="button" class="btn btn-default btn-sm jrp-cancel">' + labels.cancel + '</button>'
                    + '</div>';
            }

            html += '</div>';
            this.$popup.toggleClass('jrp-wide', this.custom).html(html);
            this.$popup.find('.jdp-disabled').removeClass('jdp-day');
            placePopup(this.$popup, this.$input);
        },

        pickDay: function (date) {
            if (!this.pendingEnd) {
                this.draftStart = startOfDay(date);
                this.draftEnd = startOfDay(date);
                this.pendingEnd = true;
            } else {
                let start = this.draftStart;
                let end = startOfDay(date);
                if (end < start) {
                    [start, end] = [end, start];
                }
                this.draftStart = start;
                this.draftEnd = new Date(end.getFullYear(), end.getMonth(), end.getDate(), 23, 59, 59);
                this.pendingEnd = false;
            }
            this.render();
        },

        hover: function (date) {
            if (this.pendingEnd && startOfDay(date) >= this.draftStart) {
                const self = this;
                this.$popup.find('.jrp-calendar td[data-time]').each(function () {
                    $(this).attr('class', self.cellClass(new Date(+$(this).data('time')), startOfDay(date)));
                });
            }
        },

        readTimes: function () {
            const read = (selector, date) => {
                const value = this.$popup.find(selector).val();
                if (value) {
                    const t = value.split(':');
                    date.setHours(+t[0] || 0, +t[1] || 0, +t[2] || 0);
                }
            };
            if (this.options.withTime) {
                read('.jrp-start-time', this.draftStart);
                read('.jrp-end-time', this.draftEnd);
            } else {
                this.draftStart.setHours(0, 0, 0, 0);
                this.draftEnd.setHours(23, 59, 59, 0);
            }
            this.startDate = this.draftStart;
            this.endDate = this.draftEnd;
        },

        apply: function () {
            this.updateInput();
            this.hide();
            const start = wrapDate(this.startDate);
            const end = wrapDate(this.endDate);
            this.callback(start, end, this.chosenLabel);
            this.$input.trigger('apply.daterangepicker', [{ startDate: start, endDate: end, chosenLabel: this.chosenLabel, element: this.$input }]);
        },

        updateInput: function () {
            this.$input.val(format(this.startDate, this.format, 'jalali') + this.options.separator + format(this.endDate, this.format, 'jalali'));
        },

        toDate: function (value) {
            if (value instanceof Date) {
                return value;
            }
            if (value && typeof value.toDate === 'function') {
                return value.toDate();
            }
            return parse(value, this.format, 'jalali') || parse(value, settings.dateformat, 'jalali') || parseIso(value);
        },

        setStartDate: function (value) {
            const date = this.toDate(value);
            if (date) {
                this.startDate = date;
                this.updateInput();
            }
        },

        setEndDate: function (value) {
            const date = this.toDate(value);
            if (date) {
                this.endDate = date;
                this.updateInput();
            }
        }
    };

    $.fn.jalaliRangePicker = function (options, callback) {
        return this.each(function () {
            const picker = new RangePicker(this, options, callback);
            $.data(this, 'jalaliRangePicker', picker);
            // Same data key as bootstrap-daterangepicker so existing code can call setStartDate()
            $.data(this, 'daterangepicker', picker);
        });
    };

    // ------------------------------------------------------------------
    // Drop-in replacement for bootstrap-datetimepicker when Jalali is active
    // ------------------------------------------------------------------
    if (isJalali()) {
        const original = $.fn.datetimepicker;
        const replacement = function (options) {
            if (typeof options === 'string') {
                return this;
            }
            let opts = typeof options === 'function' ? options({}) : (options || {});
            const bootstrapFormat = String(opts.format || '');
            const withTime = bootstrapFormat === '' || /h|H|i/.test(bootstrapFormat.replace(/yyyy|mm|dd|yy|MM|M/g, ''));
            const phpFormat = withTime ? settings.dateformat + ' ' + settings.timeformat : settings.dateformat;
            const minDate = opts.startDate ? (parse(opts.startDate, phpFormat, 'jalali') || parse(opts.startDate, settings.dateformat, 'jalali')) : null;
            return this.jalaliDatePicker({ format: phpFormat, minDate: minDate });
        };
        replacement.dates = (original && original.dates) || {};
        replacement.defaults = (original && original.defaults) || {};
        $.fn.datetimepicker = replacement;
    }

    // ------------------------------------------------------------------
    // Convert Persian / Arabic digits typed into inputs to Latin digits.
    // Values are then always readable by scripts; the Persian font still
    // shows them as Persian digits.
    // ------------------------------------------------------------------
    $(document).on('input', 'input:not([type=password]):not([type=file]), textarea', function () {
        const value = this.value;
        if (/[۰-۹٠-٩٫٬]/.test(value)) {
            const start = this.selectionStart;
            const end = this.selectionEnd;
            this.value = toLatinDigits(value);
            try {
                this.setSelectionRange(start, end);
            } catch (e) {
                // inputs such as type=number do not support selection ranges
            }
        }
    });
}(window, window.jQuery));
