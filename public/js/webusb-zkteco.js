/**
 * CoreHealth WebUSB ZKTeco Fingerprint Scanner Driver.
 *
 * Supports ZKTeco VID 0x1b55 devices (ZK9500 0x0124, SLK20R/Live20R 0x0120,
 * ZKLive20M 0x0121, ZK4500/7500/8500, and compatible SilkID/ZKFinger optical
 * scanners) directly from Chrome/Edge over WebUSB (navigator.usb).
 */
(function (window) {
    'use strict';

    var ZK_VID = 0x1b55;

    var KNOWN_MODELS = {
        0x0120: 'ZKTeco SLK20R / Live20R',
        0x0121: 'ZKTeco ZKLive20M',
        0x0122: 'ZKTeco SLK20M',
        0x0123: 'ZKTeco Live20R+',
        0x0124: 'ZKTeco ZK9500 / Live10R',
        0x0125: 'ZKTeco ZK9500R',
        0x0126: 'ZKTeco ZK8500R',
        0x0127: 'ZKTeco Live10M',
        0x0200: 'ZKTeco ZK4500',
        0x0201: 'ZKTeco ZK7500',
        0x0820: 'ZKTeco SilkID',
        0x0824: 'ZKTeco SilkID',
        0x0a00: 'ZKTeco ZK9500'
    };

    function isSupported() {
        return typeof navigator !== 'undefined' && !!navigator.usb;
    }

    function deviceKey(device) {
        if (!device) return '';
        return [
            device.vendorId.toString(16).padStart(4, '0'),
            device.productId.toString(16).padStart(4, '0'),
            device.serialNumber || ''
        ].join(':');
    }

    function deviceLabel(device) {
        if (!device) return 'Unknown Scanner';
        var pidName = KNOWN_MODELS[device.productId] || device.productName || ('ZKTeco Scanner (0x' + device.productId.toString(16).padStart(4, '0') + ')');
        var serial = device.serialNumber ? (' · S/N ' + device.serialNumber) : '';
        return pidName + serial;
    }

    function uint8ToBase64(bytes) {
        var chunks = [];
        var step = 0x8000;
        for (var i = 0; i < bytes.length; i += step) {
            chunks.push(String.fromCharCode.apply(null, bytes.subarray(i, i + step)));
        }
        return window.btoa(chunks.join(''));
    }

    /**
     * Normalize an already-corrected MCU frame (e.g. ZK9500 300x375 via ZKFPI_DetImage)
     * or downsample/fit a full raw optical/Bayer sensor frame into targetW x targetH
     * without tightly cropping out the fingertip edges.
     */
    function processSensorFrame(rawBytes, srcW, srcH, targetW, targetH, options) {
        options = options || {};
        var isMcuCorrected = !!options.isMcuCorrected;
        var out = new Uint8Array(targetW * targetH);

        var minVal = 255;
        var maxVal = 0;
        var sum = 0;
        var count = out.length;

        if (isMcuCorrected && srcW === targetW && srcH === targetH) {
            for (var i = 0; i < count; i++) {
                var v = rawBytes[i];
                out[i] = v;
                if (v < minVal) minVal = v;
                if (v > maxVal) maxVal = v;
                sum += v;
            }
        } else {
            // Raw Bayer/optical frame (e.g. 640x480 or 1600x192): map full platen proportionally
            // using fast 2x2 Bayer green/max sampling so the live feed is never cropped or laggy.
            var effW = srcW;
            var effH = srcH;
            if (options.origWidth === 1600 && rawBytes.length === 307200) {
                effW = 1600;
                effH = 192;
            } else if (rawBytes.length < effW * effH) {
                effH = Math.max(1, Math.floor(rawBytes.length / effW));
            }

            var idx = 0;
            for (var ty = 0; ty < targetH; ty++) {
                var sy = Math.min(effH - 1, Math.floor((ty * effH) / targetH));
                var sy0 = sy & ~1;
                var sy1 = Math.min(effH - 1, sy0 + 1);
                var r0 = sy0 * effW;
                var r1 = sy1 * effW;
                for (var tx = 0; tx < targetW; tx++) {
                    var sx = Math.min(effW - 1, Math.floor((tx * effW) / targetW));
                    var sx0 = sx & ~1;
                    var sx1 = Math.min(effW - 1, sx0 + 1);
                    // Green / brightest channel across 2x2 Bayer quad avoids interline stripes
                    var p00 = rawBytes[r0 + sx0];
                    var p01 = rawBytes[r0 + sx1];
                    var p10 = rawBytes[r1 + sx0];
                    var p11 = rawBytes[r1 + sx1];
                    var px = Math.max(p00, p11, (p01 + p10) >> 1);
                    out[idx++] = px;
                    if (px < minVal) minVal = px;
                    if (px > maxVal) maxVal = px;
                    sum += px;
                }
            }
        }

        var mean = sum / count;
        var varianceSum = 0;
        var darkPixels = 0;
        for (var k = 0; k < count; k++) {
            var diff = out[k] - mean;
            varianceSum += diff * diff;
            if (out[k] < 165) darkPixels++;
        }
        var stdDev = Math.sqrt(varianceSum / count);
        var darkRatio = darkPixels / count;
        var span = maxVal - minVal;

        if (span > 24) {
            var scale = 255 / span;
            for (var j = 0; j < count; j++) {
                out[j] = Math.max(0, Math.min(255, Math.round((out[j] - minVal) * scale)));
            }
        }

        var fingerPresent = isMcuCorrected
            ? (stdDev >= 10 && span >= 35)
            : (stdDev >= 15 && span >= 55 && darkRatio >= 0.08 && darkRatio <= 0.92);
        var quality = Math.max(0, Math.min(100, Math.round((stdDev / (isMcuCorrected ? 36 : 48)) * 100)));

        return {
            grayscale: out,
            width: targetW,
            height: targetH,
            fingerPresent: fingerPresent,
            quality: quality,
            stdDev: stdDev,
            span: span,
            mcuEmpty: false
        };
    }

    function renderGrayscaleToCanvas(canvas, grayscale, width, height) {
        if (!canvas) return;
        width = width || canvas.width || 300;
        height = height || canvas.height || 375;
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext('2d');
        if (!grayscale) {
            ctx.fillStyle = '#0f172a';
            ctx.fillRect(0, 0, width, height);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.35)';
            ctx.lineWidth = 2;
            ctx.strokeRect(18, 18, width - 36, height - 36);
            return;
        }
        var imgData = ctx.createImageData(width, height);
        var rgba = imgData.data;
        for (var i = 0, p = 0; i < grayscale.length; i++, p += 4) {
            var v = grayscale[i];
            rgba[p] = v;
            rgba[p + 1] = v;
            rgba[p + 2] = v;
            rgba[p + 3] = 255;
        }
        ctx.putImageData(imgData, 0, 0);
    }

    function withTimeout(promise, ms, message) {
        return new Promise(function (resolve, reject) {
            var timer = window.setTimeout(function () {
                reject(new Error(message || 'USB operation timed out.'));
            }, ms);
            promise.then(function (val) {
                window.clearTimeout(timer);
                resolve(val);
            }, function (err) {
                window.clearTimeout(timer);
                reject(err);
            });
        });
    }

    function explainUsbError(err) {
        var msg = (err && err.message) ? err.message : String(err || 'USB error');
        if (/Access denied|SecurityError/i.test(msg)) {
            return 'USB permission denied. Close other scanner apps or ensure your user has USB permission (Linux udev plugdev rule for VID 1b55).';
        }
        if (/Unable to claim interface/i.test(msg)) {
            return 'Scanner is currently in use by another tab or process. Close it and click Retry.';
        }
        if (/NotFoundError|No device selected/i.test(msg)) {
            return 'No scanner selected in the browser prompt.';
        }
        return msg;
    }

    function ZktecoScannerSession(options) {
        options = options || {};
        this.onStatus = typeof options.onStatus === 'function' ? options.onStatus : function () {};
        this.onDevicesChanged = typeof options.onDevicesChanged === 'function' ? options.onDevicesChanged : function () {};
        this.device = null;
        this.interfaceNumber = 0;
        this.bulkInEp = 2;
        this.bulkPacketSize = 64;
        this.deviceMeta = null;
        this._pollingAbort = null;
        this._boundConnect = this._handleUsbHotplug.bind(this);
        this._boundDisconnect = this._handleUsbDisconnect.bind(this);
        this._boundUnload = this.destroy.bind(this);

        if (isSupported()) {
            navigator.usb.addEventListener('connect', this._boundConnect);
            navigator.usb.addEventListener('disconnect', this._boundDisconnect);
        }
        window.addEventListener('beforeunload', this._boundUnload);
    }

    ZktecoScannerSession.prototype.destroy = function () {
        this.stopPolling();
        if (isSupported()) {
            navigator.usb.removeEventListener('connect', this._boundConnect);
            navigator.usb.removeEventListener('disconnect', this._boundDisconnect);
        }
        window.removeEventListener('beforeunload', this._boundUnload);
        return this.disconnect();
    };

    ZktecoScannerSession.prototype._handleUsbHotplug = function () {
        var self = this;
        this.listAuthorizedDevices().then(function (devices) {
            self.onDevicesChanged(devices, deviceKey(self.device));
        });
    };

    ZktecoScannerSession.prototype._handleUsbDisconnect = function (ev) {
        var self = this;
        if (this.device && ev.device === this.device) {
            this.stopPolling();
            this.device = null;
            this.deviceMeta = null;
            this.onStatus('disconnected', 'USB scanner disconnected.');
        }
        this.listAuthorizedDevices().then(function (devices) {
            self.onDevicesChanged(devices, deviceKey(self.device));
        });
    };

    ZktecoScannerSession.prototype.listAuthorizedDevices = function () {
        if (!isSupported()) return Promise.resolve([]);
        return navigator.usb.getDevices().then(function (list) {
            return list.filter(function (d) {
                return d.vendorId === ZK_VID || (d.productName && /zk|finger|silk/i.test(d.productName));
            });
        }).catch(function () {
            return [];
        });
    };

    ZktecoScannerSession.prototype.requestDevice = function (allowAllVendors) {
        if (!isSupported()) {
            return Promise.reject(new Error('WebUSB is not supported in this browser. Use Chrome or Edge over HTTPS / localhost.'));
        }
        var filters = allowAllVendors ? [] : [{ vendorId: ZK_VID }];
        var self = this;
        return navigator.usb.requestDevice({ filters: filters }).then(function (device) {
            return self.listAuthorizedDevices().then(function (all) {
                self.onDevicesChanged(all, deviceKey(device));
                return device;
            });
        });
    };

    ZktecoScannerSession.prototype.connect = function (device) {
        var self = this;
        if (!device) return Promise.reject(new Error('Select a USB scanner first.'));

        return this.disconnect().then(function () {
            self.onStatus('connecting', 'Opening ' + deviceLabel(device) + '…');
            return device.open();
        }).then(function () {
            if (!device.configuration) {
                return device.selectConfiguration(1);
            }
        }).then(function () {
            var iface = (device.configuration && device.configuration.interfaces && device.configuration.interfaces[0]) || null;
            self.interfaceNumber = iface ? iface.interfaceNumber : 0;
            self.bulkPacketSize = 64;
            if (iface && iface.alternates && iface.alternates[0]) {
                var eps = iface.alternates[0].endpoints || [];
                for (var i = 0; i < eps.length; i++) {
                    if (eps[i].direction === 'in' && eps[i].type === 'bulk') {
                        self.bulkInEp = eps[i].endpointNumber;
                        self.bulkPacketSize = eps[i].packetSize || 64;
                        break;
                    }
                }
            }
            return device.claimInterface(self.interfaceNumber);
        }).then(function () {
            // ZK9500 / Live10R (0x0124) requires the 16-byte 0x80 handshake before EEPROM/capture.
            // Older SLK20R (0x0120) devices may ignore or stall 0x80, so ignore errors here.
            return device.controlTransferOut({
                requestType: 'vendor',
                recipient: 'device',
                request: 0x80,
                value: 0,
                index: 0
            }, new Uint8Array(16)).then(function () {
                return device.transferIn(self.bulkInEp, 4);
            }).catch(function () {
                return null;
            });
        }).then(function () {
            return device.controlTransferOut({
                requestType: 'vendor',
                recipient: 'device',
                request: 0xe0,
                value: 0,
                index: 0
            });
        }).then(function () {
            return self._readDeviceMeta(device).then(function (meta) {
                return self._initializeSensor(device, meta).then(function () {
                    return meta;
                });
            });
        }).then(function (meta) {
            self.device = device;
            self.deviceMeta = meta;
            var label = meta.model ? ('ZKTeco ' + meta.model + (meta.serial ? ' · S/N ' + meta.serial : '')) : deviceLabel(device);
            self.onStatus('connected', 'Connected: ' + label);
            return meta;
        }).catch(function (err) {
            var friendly = explainUsbError(err);
            self.onStatus('error', friendly);
            return device.close().catch(function () {}).then(function () {
                throw new Error(friendly);
            });
        });
    };

    ZktecoScannerSession.prototype._readEepromRange = function (device, start, count) {
        var bytes = new Uint8Array(count);
        var chain = Promise.resolve();
        for (var i = 0; i < count; i++) {
            (function (idx, addr) {
                chain = chain.then(function () {
                    return device.controlTransferIn({
                        requestType: 'vendor',
                        recipient: 'device',
                        request: 0xe7,
                        value: 0,
                        index: addr
                    }, 1).then(function (res) {
                        bytes[idx] = (res && res.data && res.data.byteLength > 0) ? res.data.getUint8(0) : 0;
                    }).catch(function () {
                        bytes[idx] = 0;
                    });
                });
            })(i, start + i);
        }
        return chain.then(function () { return bytes; });
    };

    ZktecoScannerSession.prototype._setGpio = function (device, gpio, value) {
        return device.controlTransferOut({
            requestType: 'vendor',
            recipient: 'device',
            request: 0xe1,
            value: value & 0xffff,
            index: gpio & 0xff
        }).catch(function () { return null; });
    };

    ZktecoScannerSession.prototype._writeCamera = function (device, reg, value) {
        return device.controlTransferOut({
            requestType: 'vendor',
            recipient: 'device',
            request: 0xe3,
            value: value & 0xff,
            index: reg & 0xff
        }).catch(function () { return null; });
    };

    ZktecoScannerSession.prototype._initializeSensor = function (device, meta) {
        var self = this;

        // Check GPIO 0x55 to distinguish MCU-corrected sensors (e.g. ZK9500 [0x0c, 0x03])
        // from host-corrected raw sensors (e.g. SLK20R/Live20R where b0 <= 4 && b1 <= 1).
        return device.controlTransferIn({
            requestType: 'vendor',
            recipient: 'device',
            request: 0xe2,
            value: 0,
            index: 0x55
        }, 2).then(function (res) {
            if (res && res.data && res.data.byteLength >= 2) {
                var b0 = res.data.getUint8(0);
                var b1 = res.data.getUint8(1);
                meta.mcuMode = (b0 > 4 || b1 > 1);
                meta.hwRevision = [b0, b1];
            } else {
                meta.mcuMode = false;
            }
        }).catch(function () {
            meta.mcuMode = false;
        }).then(function () {
            return self._readEepromRange(device, 0x00, 0x1e).then(function (ee) {
                var u16 = function (off) { return ee[off] | (ee[off + 1] << 8); };
                var csum = 0;
                for (var w = 0; w < 14; w++) csum = (csum + u16(w * 2)) & 0xffff;
                if (csum === u16(28)) {
                    var origW = u16(4);
                    var origH = u16(6);
                    var tgtW = u16(24) & 0x0fff;
                    var tgtH = u16(26);
                    if (origW >= 160 && origW <= 2400 && origH >= 120 && origH <= 2400) {
                        meta.origWidth = origW;
                        meta.origHeight = origH;
                    }
                    if (tgtW >= 128 && tgtW <= 1200 && tgtH >= 128 && tgtH <= 1200) {
                        meta.targetWidth = tgtW;
                        meta.targetHeight = tgtH;
                    }
                }
                if (meta.mcuMode) {
                    meta.sensorWidth = meta.targetWidth;
                    meta.sensorHeight = meta.targetHeight;
                }
            });
        }).then(function () {
            // GetExposureParameters + SetExposureParameters (EEPROM 0x30..0x3b)
            return self._readEepromRange(device, 0x30, 12).then(function (exp) {
                var i16 = function (off) {
                    var v = exp[off] | (exp[off + 1] << 8);
                    return (v & 0x8000) ? (v - 0x10000) : v;
                };
                var sum = 0;
                for (var i = 0; i < 5; i++) sum = (sum + (exp[i * 2] | (exp[i * 2 + 1] << 8))) & 0xffff;
                var expected = exp[10] | (exp[11] << 8);
                if (sum !== expected) return;

                var w0 = exp[0] | (exp[1] << 8);
                var w1 = i16(2), w2 = i16(4), w3 = i16(6), w4 = i16(8);
                var writes = [];
                if (w1 > 0) writes.push([0xa5, w1], [0xa6, w1]);
                if (w2 > 0) writes.push([0xa3, w2], [0xa4, w2]);
                if (w3 > 0) writes.push([0xa9, w3], [0xaa, w3]);
                if (w4 > 0) writes.push([0xa7, w4], [0xa8, w4]);
                if (w0 !== 0) writes.push([0x03, (w0 >> 8) & 0xff], [0x04, w0 & 0xff]);

                var seq = Promise.resolve();
                writes.forEach(function (pair) {
                    seq = seq.then(function () { return self._writeCamera(device, pair[0], pair[1]); });
                });
                return seq;
            });
        }).then(function () {
            // GetLEDParameters + SetLEDParameters (EEPROM 0x70..0x79)
            return self._readEepromRange(device, 0x70, 10).then(function (led) {
                var sum = 1;
                for (var i = 0; i < 9; i++) sum = (sum + led[i]) & 0xff;
                if (sum !== led[9]) return;

                var seq = Promise.resolve();
                for (var ch = 0; ch < 6; ch++) {
                    if (led[ch] > 0) {
                        (function (gpio, val) {
                            seq = seq.then(function () {
                                return self._setGpio(device, gpio, (val << 8) + 1);
                            });
                        })(ch, led[ch]);
                    }
                }
                return seq;
            });
        }).then(function () {
            // Turn on optical platen LEDs and configure MCU/raw capture GPIOs
            var tasks = Promise.resolve()
                .then(function () { return self._setGpio(device, 6, 0x8001); })
                .then(function () { return self._setGpio(device, 7, 0x8001); })
                .then(function () { return self._setGpio(device, 8, 0x8001); });

            if (meta.mcuMode) {
                tasks = tasks
                    .then(function () { return self._setGpio(device, 0x32, 0); })
                    .then(function () { return self._setGpio(device, 0x31, 1); })
                    .then(function () { return self._setGpio(device, 0x30, 3); });
            } else {
                tasks = tasks
                    .then(function () { return self._setGpio(device, 0x15, 0); })
                    .then(function () { return self._setGpio(device, 0x31, 0); });
            }
            return tasks;
        });
    };

    ZktecoScannerSession.prototype._readDeviceMeta = function (device) {
        var meta = {
            vendorId: device.vendorId,
            productId: device.productId,
            model: KNOWN_MODELS[device.productId] || device.productName || 'ZKTeco',
            serial: device.serialNumber || '',
            mcuMode: false,
            origWidth: 640,
            origHeight: 480,
            targetWidth: 300,
            targetHeight: 375,
            sensorWidth: 640,
            sensorHeight: 480
        };

        // Read model & serial string from EEPROM 0xb0..0xf0 when supported
        return this._readEepromRange(device, 0xb0, 0x40).then(function (bytes) {
            var ascii = function (start, len) {
                var s = '';
                for (var i = 0; i < len && (start + i) < bytes.length; i++) {
                    var c = bytes[start + i];
                    if (c === 0) break;
                    if (c >= 32 && c < 127) s += String.fromCharCode(c);
                }
                return s.trim();
            };
            var m = ascii(24, 16);
            var sn = ascii(40, 24);
            if (m) meta.model = m;
            if (sn) meta.serial = sn;
            return meta;
        }).catch(function () {
            return meta;
        });
    };

    ZktecoScannerSession.prototype.disconnect = function () {
        this.stopPolling();
        var dev = this.device;
        var meta = this.deviceMeta;
        this.device = null;
        this.deviceMeta = null;
        if (!dev) {
            return Promise.resolve();
        }
        var self = this;
        var iface = this.interfaceNumber;
        this.onStatus('disconnected', 'Scanner disconnected.');
        return Promise.resolve()
            .then(function () { return self._setGpio(dev, 0x15, 0); })
            .then(function () { return (meta && meta.mcuMode) ? self._setGpio(dev, 0x30, 0) : null; })
            .catch(function () {})
            .then(function () { return dev.releaseInterface(iface).catch(function () {}); })
            .then(function () { return dev.close().catch(function () {}); });
    };

    ZktecoScannerSession.prototype._captureMcuDetFrame = function (dev, meta) {
        var self = this;
        var targetW = meta.targetWidth || 300;
        var targetH = meta.targetHeight || 375;
        var expectedBytes = targetW * targetH;
        var pkt = self.bulkPacketSize || 64;
        var alignedBytes = Math.ceil(expectedBytes / pkt) * pkt + pkt;

        return withTimeout(dev.controlTransferIn({
            requestType: 'vendor',
            recipient: 'device',
            request: 0xea,
            value: 0,
            index: 0
        }, 1), 1500, 'Scanner status check timed out.').then(function (det) {
            var ready = (det && det.data && det.data.byteLength > 0) ? det.data.getUint8(0) : 0;
            if (ready !== 1) {
                return {
                    grayscale: null,
                    width: targetW,
                    height: targetH,
                    fingerPresent: false,
                    quality: 0,
                    stdDev: 0,
                    span: 0,
                    mcuEmpty: true
                };
            }
            return withTimeout(
                dev.transferIn(self.bulkInEp, alignedBytes),
                3000,
                'Scanner fingerprint read timed out.'
            ).then(function (res) {
                if (!res || !res.data || res.data.byteLength < expectedBytes) {
                    return {
                        grayscale: null,
                        width: targetW,
                        height: targetH,
                        fingerPresent: false,
                        quality: 0,
                        stdDev: 0,
                        span: 0,
                        mcuEmpty: true
                    };
                }
                var raw = new Uint8Array(res.data.buffer, res.data.byteOffset, expectedBytes);
                var processed = processSensorFrame(raw, targetW, targetH, targetW, targetH, { isMcuCorrected: true });
                if (processed.fingerPresent) {
                    processed.imageBase64 = uint8ToBase64(processed.grayscale);
                }
                return processed;
            });
        }, function () {
            // If 0xea is unsupported on a specific firmware variant, switch cleanly to 0xe5 raw capture
            meta.mcuMode = false;
            return self._captureRawFrame(dev, meta);
        });
    };

    ZktecoScannerSession.prototype._captureRawFrame = function (dev, meta) {
        var self = this;
        var srcW = (meta && meta.origWidth === 1600) ? 640 : ((meta && meta.sensorWidth) || 640);
        var srcH = (meta && meta.origWidth === 1600) ? 480 : ((meta && meta.sensorHeight) || 480);
        var targetW = (meta && meta.targetWidth) || 300;
        var targetH = (meta && meta.targetHeight) || 375;
        var frameSize = srcW * srcH;

        return this._setGpio(dev, 0x15, 0x0f).then(function () {
            return withTimeout(dev.controlTransferOut({
                requestType: 'vendor',
                recipient: 'device',
                request: 0xe5,
                value: 0,
                index: 0
            }), 2000, 'Scanner frame trigger timed out.').catch(function () {
                return dev.controlTransferIn({
                    requestType: 'vendor',
                    recipient: 'device',
                    request: 0xe5,
                    value: 0,
                    index: 0
                }, 5).catch(function () { return null; });
            });
        }).then(function () {
            return withTimeout(
                dev.transferIn(self.bulkInEp, frameSize),
                3500,
                'Scanner image read timed out. Disconnect and reconnect the scanner.'
            );
        }).then(function (res) {
            if (!res || !res.data || res.data.byteLength < frameSize) {
                throw new Error('Incomplete frame from scanner (' + (res && res.data ? res.data.byteLength : 0) + ' bytes).');
            }
            var raw = new Uint8Array(res.data.buffer, res.data.byteOffset, res.data.byteLength);
            var processed = processSensorFrame(raw, srcW, srcH, targetW, targetH, {
                isMcuCorrected: false,
                origWidth: meta ? meta.origWidth : srcW
            });
            if (processed.fingerPresent) {
                processed.imageBase64 = uint8ToBase64(processed.grayscale);
            }
            return processed;
        });
    };

    ZktecoScannerSession.prototype.captureFrame = function () {
        var dev = this.device;
        if (!dev || !dev.opened) {
            return Promise.reject(new Error('Scanner is not connected.'));
        }
        var meta = this.deviceMeta || { targetWidth: 300, targetHeight: 375, sensorWidth: 640, sensorHeight: 480 };
        if (meta.mcuMode) {
            return this._captureMcuDetFrame(dev, meta);
        }
        return this._captureRawFrame(dev, meta);
    };

    ZktecoScannerSession.prototype.stopPolling = function () {
        if (this._pollingAbort) {
            this._pollingAbort.aborted = true;
            this._pollingAbort = null;
        }
    };

    ZktecoScannerSession.prototype.waitForFingerCapture = function (options) {
        options = options || {};
        var minQuality = options.minQuality || 25;
        var timeoutMs = options.timeoutMs || 25000;
        var onFrame = typeof options.onFrame === 'function' ? options.onFrame : function () {};
        var self = this;

        this.stopPolling();
        var token = { aborted: false };
        this._pollingAbort = token;
        var startedAt = Date.now();
        var stableHits = 0;
        var lastWasEmpty = false;

        function step() {
            if (token.aborted) {
                return Promise.reject(new Error('Scan cancelled.'));
            }
            if (Date.now() - startedAt > timeoutMs) {
                return Promise.reject(new Error('Scan timed out waiting for a finger. Place your finger flat on the glass and try again.'));
            }
            return self.captureFrame().then(function (frame) {
                if (frame.mcuEmpty) {
                    if (!lastWasEmpty) {
                        lastWasEmpty = true;
                        onFrame(frame);
                    }
                    stableHits = 0;
                } else {
                    lastWasEmpty = false;
                    onFrame(frame);
                    var requiredHits = (self.deviceMeta && self.deviceMeta.mcuMode) ? 1 : 2;
                    if (frame.fingerPresent && frame.quality >= minQuality) {
                        stableHits++;
                        if (stableHits >= requiredHits) {
                            self._pollingAbort = null;
                            return frame;
                        }
                    } else {
                        stableHits = 0;
                    }
                }
                var delay = (self.deviceMeta && self.deviceMeta.mcuMode) ? 90 : 120;
                return new Promise(function (resolve) {
                    window.setTimeout(resolve, delay);
                }).then(step);
            }).catch(function (err) {
                if (token.aborted) throw err;
                if (Date.now() - startedAt > timeoutMs) throw err;
                return new Promise(function (resolve) {
                    window.setTimeout(resolve, 220);
                }).then(step);
            });
        }

        return step();
    };

    ZktecoScannerSession.prototype.waitForFingerLift = function (options) {
        options = options || {};
        var timeoutMs = options.timeoutMs || 7000;
        var onFrame = typeof options.onFrame === 'function' ? options.onFrame : function () {};
        var self = this;
        var token = { aborted: false };
        this._pollingAbort = token;
        var startedAt = Date.now();

        function step() {
            if (token.aborted) return Promise.resolve();
            if (Date.now() - startedAt > timeoutMs) return Promise.resolve();
            return self.captureFrame().then(function (frame) {
                if (!frame.fingerPresent) {
                    onFrame(frame);
                    self._pollingAbort = null;
                    return;
                }
                var delay = (self.deviceMeta && self.deviceMeta.mcuMode) ? 90 : 120;
                return new Promise(function (resolve) {
                    window.setTimeout(resolve, delay);
                }).then(step);
            }).catch(function () {
                return null;
            });
        }

        return step();
    };

    window.ZktecoWebUsb = {
        ZK_VID: ZK_VID,
        isSupported: isSupported,
        deviceKey: deviceKey,
        deviceLabel: deviceLabel,
        renderGrayscaleToCanvas: renderGrayscaleToCanvas,
        explainUsbError: explainUsbError,
        Session: ZktecoScannerSession
    };
})(window);
