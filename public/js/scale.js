/*
 * Reads the weight from a scale connected to this computer (USB or serial) using the
 * Web Serial API (Chrome / Edge, on https or localhost). Most shop scales send their
 * reading continuously as text such as "ST,GS,+  0.400kg"; the last stable reading is
 * used. Settings come from window.OSPOS_SCALE.
 */
(function (global) {
    'use strict';

    const READ_WINDOW_MS = 1500;
    const DEFAULT_PATTERN = '([-+]?\\d+(?:[.,]\\d+)?)\\s*(kg|g)?';

    let port = null;

    function settings() {
        return global.OSPOS_SCALE || { enabled: false };
    }

    /**
     * Extracts the weight in kilograms from the text a scale sent, or null.
     * Lines marked unstable ("US") are skipped while a stable one exists.
     */
    function parseReading(text, pattern, defaultUnit) {
        const regex = new RegExp(pattern || DEFAULT_PATTERN, 'i');
        const lines = String(text).split(/[\r\n\u0002\u0003]+/).map(function (line) {
            return line.trim();
        }).filter(function (line) {
            return line !== '';
        });

        const stable = lines.filter(function (line) {
            return !/\bUS\b/i.test(line);
        });
        const candidates = (stable.length ? stable : lines).reverse();

        for (const line of candidates) {
            const match = line.match(regex);

            if (!match) {
                continue;
            }

            const value = parseFloat(String(match[1]).replace(',', '.'));

            if (isNaN(value)) {
                continue;
            }

            const unit = (match[2] || defaultUnit || 'kg').toLowerCase();
            const kilograms = unit === 'g' ? value / 1000 : value;

            return Math.round(kilograms * 1000) / 1000;
        }

        return null;
    }

    async function openPort() {
        if (port) {
            return port;
        }

        const known = await navigator.serial.getPorts();
        port = known.length ? known[0] : await navigator.serial.requestPort();

        await port.open({ baudRate: settings().baudRate || 9600 });

        return port;
    }

    async function readText() {
        const serialPort = await openPort();
        const decoder = new TextDecoder();
        const reader = serialPort.readable.getReader();
        let text = '';

        const timer = setTimeout(function () {
            reader.cancel().catch(function () {});
        }, READ_WINDOW_MS);

        try {
            while (true) {
                const { value, done } = await reader.read();

                if (done) {
                    break;
                }

                text += decoder.decode(value, { stream: true });
            }
        } finally {
            clearTimeout(timer);
            reader.releaseLock();
        }

        return text;
    }

    async function readWeight() {
        if (!('serial' in navigator)) {
            throw new Error(settings().messages.unsupported);
        }

        const text = await readText();
        const weight = parseReading(text, settings().pattern, settings().unit);

        if (weight === null || weight <= 0) {
            throw new Error(settings().messages.no_reading);
        }

        return weight;
    }

    global.OsposScale = { parseReading: parseReading, readWeight: readWeight };

    if (typeof global.jQuery === 'undefined') {
        return;
    }

    global.jQuery(function ($) {
        $(document).on('click', '.scale-read', async function () {
            const button = $(this);
            button.prop('disabled', true);

            try {
                const weight = await readWeight();
                $(button.data('target')).val(String(weight));

                if (button.data('submit')) {
                    $(button.data('submit')).submit();
                } else {
                    $('#item').focus();
                }
            } catch (error) {
                port = null;
                $.notify({ message: error && error.message ? error.message : settings().messages.failed }, { type: 'danger' });
            } finally {
                button.prop('disabled', false);
            }
        });
    });
})(typeof window !== 'undefined' ? window : globalThis);
