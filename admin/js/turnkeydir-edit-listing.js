(function($) {
    'use strict';

    var P = window.turnkeydir_edit_params || {};
    var formDirty = false;
    var isSaving = false;

    // Inline SVG icons used in JS-generated markup
    var icons = {
        success: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        error:   '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        info:    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
    };

    $(document).ready(function() {
        initLivePreview();
        initSectionToggles();
        initWorkingHoursEditor();
        initImageDropzone();
        initLocationMap();
        initFieldRevert();
        initUnsavedWarning();
        initKeyboardShortcuts();
        initFormSubmit();
    });

    // ─── Form Submit ────────────────────────────────────────────

    function initFormSubmit() {
        $('#tkd-edit-listing-form').on('submit', function(e) {
            e.preventDefault();
            if (isSaving) return;

            isSaving = true;
            var $btn = $('#tkd-save-btn');
            var originalHtml = $btn.html();

            $btn.prop('disabled', true).html(
                '<span class="tkd-el-spinner"></span> ' + (P.edit_in_progress || 'Saving...')
            );

            showMessage('info', P.edit_in_progress || 'Saving...');

            $.ajax({
                url: P.ajax_url,
                type: 'POST',
                data: $(this).serialize() + '&action=turnkeydir_save_listing',
                dataType: 'json',
                success: function(response) {
                    isSaving = false;
                    $btn.prop('disabled', false).html(originalHtml);

                    if (response.success) {
                        formDirty = false;
                        $('#tkd-edit-listing-form').removeClass('tkd-el-form-dirty');
                        showMessage('success', response.data.message);

                        if (response.data.redirect) {
                            setTimeout(function() {
                                window.location.href = response.data.redirect;
                            }, 1200);
                        }
                    } else {
                        showMessage('error', response.data || P.edit_error || 'Save failed.');
                    }
                },
                error: function() {
                    isSaving = false;
                    $btn.prop('disabled', false).html(originalHtml);
                    showMessage('error', P.edit_error || 'Save failed.');
                }
            });
        });
    }

    // ─── Live Preview ───────────────────────────────────────────

    function initLivePreview() {
        $(document).on('input', '.tkd-live-update', function() {
            var target = $(this).data('preview-target');
            var value = $(this).val();
            if (target) {
                $('#' + target).text(value);
            }
        });
    }

    // ─── Section Toggles ────────────────────────────────────────

    function initSectionToggles() {
        $(document).on('click', '.tkd-el-section-header[data-toggle]', function(e) {
            e.preventDefault();
            var $section = $(this).closest('.tkd-el-section');
            $section.toggleClass('collapsed');

            if (!$section.hasClass('collapsed') && $section.find('#tkd-location-map').length) {
                setTimeout(function() {
                    if (window._turnkeydirMap) {
                        window._turnkeydirMap.invalidateSize();
                    }
                }, 100);
            }
        });
    }

    // ─── Drag-and-Drop Image Upload ─────────────────────────────

    function initImageDropzone() {
        var $dropzone = $('#tkd-dropzone');
        var $fileInput = $('#tkd-image-upload');
        var $preview = $('#tkd-upload-preview');
        var $progress = $('#tkd-upload-progress');
        var maxSize = 50 * 1024 * 1024; // 50MB

        if (!$dropzone.length) return;

        $dropzone.on('click', function(e) {
            e.stopPropagation();
            $fileInput.trigger('click');
        });

        $fileInput.on('click', function(e) {
            e.stopPropagation();
        });

        $dropzone.on('dragover dragenter', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).addClass('dragover');
        });

        $dropzone.on('dragleave', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var rect = this.getBoundingClientRect();
            var x = e.originalEvent.clientX;
            var y = e.originalEvent.clientY;
            if (x < rect.left || x > rect.right || y < rect.top || y > rect.bottom) {
                $(this).removeClass('dragover');
            }
        });

        $dropzone.on('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).removeClass('dragover');
            var files = e.originalEvent.dataTransfer.files;
            if (files && files.length > 0) {
                handleFile(files[0]);
            }
        });

        $fileInput.on('change', function() {
            if (this.files && this.files[0]) {
                handleFile(this.files[0]);
            }
        });

        $('#tkd-upload-remove').on('click', function(e) {
            e.preventDefault();
            $fileInput.val('');
            $preview.hide();
            $dropzone.show();
        });

        function handleFile(file) {
            var validTypes = [
                'image/jpeg', 'image/png', 'image/gif', 'image/webp',
                'image/heic', 'image/heif', 'image/avif',
                'image/bmp', 'image/tiff'
            ];
            var ext = file.name.split('.').pop().toLowerCase();
            var validExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'avif', 'bmp', 'tiff', 'tif'];

            var typeOk = validTypes.indexOf(file.type) !== -1;
            var extOk = validExts.indexOf(ext) !== -1;

            if (!typeOk && !extOk) {
                showMessage('error', 'Invalid file type. Supported: JPEG, PNG, GIF, WebP, HEIC, AVIF, BMP, TIFF.');
                return;
            }
            if (file.size > maxSize) {
                showMessage('error', 'File is too large. Maximum size is 50MB.');
                return;
            }

            var canPreview = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];
            if (canPreview.indexOf(file.type) !== -1) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    $('#tkd-upload-thumb').attr('src', e.target.result).show();
                };
                reader.readAsDataURL(file);
            } else {
                $('#tkd-upload-thumb').hide();
            }

            $('#tkd-upload-name').text(file.name);
            $('#tkd-upload-size').text(formatFileSize(file.size));
            $preview.show();
            $dropzone.hide();

            uploadFile(file);
        }

        function uploadFile(file) {
            $progress.show();
            var $fill = $('#tkd-progress-fill');
            $fill.addClass('indeterminate').css('width', '');

            var formData = new FormData();
            formData.append('action', 'turnkeydir_upload_image');
            formData.append('nonce', $('#nonce').val());
            formData.append('listing_id', $('input[name="listing_id"]').val());
            formData.append('image', file);

            $.ajax({
                url: P.ajax_url,
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                dataType: 'json',
                xhr: function() {
                    var xhr = new window.XMLHttpRequest();
                    xhr.upload.addEventListener('progress', function(evt) {
                        if (evt.lengthComputable) {
                            var pct = Math.round((evt.loaded / evt.total) * 100);
                            $fill.removeClass('indeterminate').css('width', pct + '%');
                        }
                    }, false);
                    return xhr;
                },
                success: function(response) {
                    $progress.hide();
                    $fill.removeClass('indeterminate').css('width', '0%');

                    if (response.success) {
                        var $previewImg = $('#tkd-preview-img');
                        if ($previewImg.is('img')) {
                            $previewImg.attr('src', response.data.url);
                        } else {
                            $previewImg.replaceWith(
                                '<img id="tkd-preview-img" class="tkd-el-preview-img" src="' +
                                escHtml(response.data.url) + '" alt="Business Image">'
                            );
                        }
                        $('#mapillary_image_url').val(response.data.url);
                        showMessage('success', response.data.message);
                    } else {
                        showMessage('error', response.data || P.upload_error || 'Upload failed.');
                    }
                },
                error: function() {
                    $progress.hide();
                    $fill.removeClass('indeterminate').css('width', '0%');
                    showMessage('error', P.upload_error || 'Upload failed.');
                }
            });
        }

        function formatFileSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1048576).toFixed(1) + ' MB';
        }
    }

    // ─── Working Hours Editor ───────────────────────────────────

    function initWorkingHoursEditor() {
        var $container = $('#tkd-hours-editor');
        var $hidden = $('#working_hours');

        if (!$container.length || !$hidden.length) return;

        var dayLabels = P.days || {};
        var days = [
            { key: 'Monday',    label: dayLabels.monday    || 'Monday' },
            { key: 'Tuesday',   label: dayLabels.tuesday   || 'Tuesday' },
            { key: 'Wednesday', label: dayLabels.wednesday || 'Wednesday' },
            { key: 'Thursday',  label: dayLabels.thursday  || 'Thursday' },
            { key: 'Friday',    label: dayLabels.friday    || 'Friday' },
            { key: 'Saturday',  label: dayLabels.saturday  || 'Saturday' },
            { key: 'Sunday',    label: dayLabels.sunday    || 'Sunday' }
        ];

        var rawVal = $hidden.val();
        var hours = parseHoursData(rawVal);

        $.each(days, function(i, day) {
            var dayInfo = getDayInfo(hours, day.key);
            var isClosed = dayInfo.closed;

            var rowHtml =
                '<div class="tkd-el-hours-row' + (isClosed ? ' is-closed' : '') + '" data-day="' + day.key + '">' +
                    '<span class="tkd-el-hours-day">' + escHtml(day.label) + '</span>' +
                    '<div class="tkd-el-hours-times">' +
                        '<input type="time" class="tkd-hours-open" value="' + dayInfo.open + '"' + (isClosed ? ' disabled' : '') + '>' +
                        '<span class="tkd-el-hours-sep">to</span>' +
                        '<input type="time" class="tkd-hours-close" value="' + dayInfo.close + '"' + (isClosed ? ' disabled' : '') + '>' +
                    '</div>' +
                    '<label class="tkd-el-hours-closed-label">' +
                        '<input type="checkbox" class="tkd-hours-closed"' + (isClosed ? ' checked' : '') + '> Closed' +
                    '</label>' +
                '</div>';

            $container.append(rowHtml);
        });

        $container.on('change', 'input', function() {
            var $row = $(this).closest('.tkd-el-hours-row');
            if ($(this).hasClass('tkd-hours-closed')) {
                var closed = $(this).is(':checked');
                $row.toggleClass('is-closed', closed);
                $row.find('.tkd-hours-open, .tkd-hours-close').prop('disabled', closed);
            }
            serializeHours();
            markDirty();
        });

        function serializeHours() {
            var result = {};
            $container.find('.tkd-el-hours-row').each(function() {
                var day = $(this).data('day');
                var closed = $(this).find('.tkd-hours-closed').is(':checked');
                if (closed) {
                    result[day] = 'Closed';
                } else {
                    var openVal = $(this).find('.tkd-hours-open').val() || '09:00';
                    var closeVal = $(this).find('.tkd-hours-close').val() || '17:00';
                    result[day] = formatTo12h(openVal) + '-' + formatTo12h(closeVal);
                }
            });
            $hidden.val(JSON.stringify(result));
        }

        function getDayInfo(parsed, dayKey) {
            var raw = parsed[dayKey];
            if (!raw) {
                return { open: '09:00', close: '17:00', closed: false };
            }
            if (typeof raw === 'string') {
                var lc = raw.toLowerCase().trim();
                if (lc === 'closed') {
                    return { open: '09:00', close: '17:00', closed: true };
                }
                var timeRange = parseTimeRange(raw);
                if (timeRange) return timeRange;
            }
            return { open: '09:00', close: '17:00', closed: false };
        }

        function parseHoursData(val) {
            if (!val || !val.trim()) return {};
            val = val.trim();
            val = val.replace(/^\(/, '{').replace(/\)$/, '}');
            val = val.replace(/'/g, '"');
            val = val.replace(/(\b\w+)\s*:/g, function(match, key) {
                if (key === 'true' || key === 'false' || key === 'null') return match;
                return '"' + key + '":';
            });
            val = val.replace(/,\s*([}\]])/g, '$1');
            try {
                return JSON.parse(val);
            } catch (e) {
                return {};
            }
        }

        function parseTimeRange(str) {
            str = str.trim();
            var parts = str.split(/\s*[-–]\s*/);
            if (parts.length === 2) {
                return {
                    open: convertTo24h(parts[0].trim()),
                    close: convertTo24h(parts[1].trim()),
                    closed: false
                };
            }
            return null;
        }

        function convertTo24h(timeStr) {
            if (/^\d{1,2}:\d{2}$/.test(timeStr)) return padTime(timeStr);
            var match = timeStr.match(/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)$/i);
            if (!match) return timeStr;
            var h = parseInt(match[1], 10);
            var m = match[2] ? parseInt(match[2], 10) : 0;
            var period = match[3].toUpperCase();
            if (period === 'PM' && h < 12) h += 12;
            if (period === 'AM' && h === 12) h = 0;
            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        }

        function padTime(t) {
            var parts = t.split(':');
            var h = parseInt(parts[0], 10);
            var m = parts[1] || '00';
            return (h < 10 ? '0' : '') + h + ':' + m;
        }

        function formatTo12h(time24) {
            var parts = time24.split(':');
            var h = parseInt(parts[0], 10);
            var m = parts[1] || '00';
            var period = h >= 12 ? 'PM' : 'AM';
            if (h > 12) h -= 12;
            if (h === 0) h = 12;
            return h + ':' + m + period;
        }

        serializeHours();
    }

    // ─── Field Revert ───────────────────────────────────────────

    function initFieldRevert() {
        $(document).on('click', '.tkd-el-revert-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var fieldName = $btn.data('field');
            var originalValue = $btn.data('original');

            if (!confirm(P.revert_confirm || 'Revert this field to its original value?')) {
                return;
            }

            $btn.prop('disabled', true);

            $.ajax({
                url: P.ajax_url,
                type: 'POST',
                data: {
                    action: 'turnkeydir_revert_field',
                    nonce: $('#nonce').val(),
                    listing_id: $('input[name="listing_id"]').val(),
                    field_name: fieldName
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var val = response.data.original_value || originalValue || '';
                        var $field = $('#' + fieldName);
                        $field.val(val);
                        $btn.closest('.tkd-el-field-group').removeClass('has-override');
                        $btn.remove();
                        $field.trigger('input');
                        showMessage('success', response.data.message);
                    } else {
                        showMessage('error', response.data || 'Failed to revert.');
                        $btn.prop('disabled', false);
                    }
                },
                error: function() {
                    showMessage('error', 'Failed to revert field.');
                    $btn.prop('disabled', false);
                }
            });
        });
    }

    // ─── Unsaved Changes Warning ────────────────────────────────

    function initUnsavedWarning() {
        $('#tkd-edit-listing-form').on('input change', 'input, textarea, select', function() {
            markDirty();
        });

        $(window).on('beforeunload', function() {
            if (formDirty && !isSaving) {
                return 'You have unsaved changes. Are you sure you want to leave?';
            }
        });
    }

    function markDirty() {
        if (!formDirty) {
            formDirty = true;
            $('#tkd-edit-listing-form').addClass('tkd-el-form-dirty');
        }
    }

    // ─── Keyboard Shortcuts ─────────────────────────────────────

    function initKeyboardShortcuts() {
        $(document).on('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                $('#tkd-edit-listing-form').trigger('submit');
            }
        });
    }

    // ─── Location Map ───────────────────────────────────────────

    function initLocationMap() {
        if ($('#tkd-location-map').length === 0) return;
        if (typeof L === 'undefined') return;

        var lat = parseFloat($('#latitude').val()) || 0;
        var lng = parseFloat($('#longitude').val()) || 0;

        if (lat === 0 && lng === 0) {
            lat = 40.7128;
            lng = -74.0060;
        }

        var map = L.map('tkd-location-map').setView([lat, lng], 13);
        window._turnkeydirMap = map;

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        var marker = L.marker([lat, lng], { draggable: true }).addTo(map);

        marker.on('dragend', function() {
            var pos = marker.getLatLng();
            $('#latitude').val(pos.lat.toFixed(6));
            $('#longitude').val(pos.lng.toFixed(6));
            markDirty();
        });

        $('#latitude, #longitude').on('change', function() {
            var newLat = parseFloat($('#latitude').val()) || 0;
            var newLng = parseFloat($('#longitude').val()) || 0;
            if (newLat !== 0 && newLng !== 0) {
                marker.setLatLng([newLat, newLng]);
                map.setView([newLat, newLng], 13);
            }
        });

        $('#tkd-location-search-button').on('click', function(e) {
            e.preventDefault();
            var query = $('#tkd-location-search').val();
            if (!query) return;

            var $status = $('#tkd-location-search-status');
            $status.text('Searching...').show();

            $.ajax({
                url: P.ajax_url,
                type: 'GET',
                data: {
                    action: 'turnkeydir_geocode_address',
                    nonce: $('#nonce').val(),
                    address: query
                },
                dataType: 'json',
                success: function(response) {
                    $status.hide();
                    if (response.success && response.data.length > 0) {
                        var result = response.data[0];
                        var newLat = parseFloat(result.lat);
                        var newLng = parseFloat(result.lon);
                        marker.setLatLng([newLat, newLng]);
                        map.setView([newLat, newLng], 15);
                        $('#latitude').val(newLat.toFixed(6));
                        $('#longitude').val(newLng.toFixed(6));
                        if (result.address) {
                            if (result.address.city) $('#city').val(result.address.city);
                            if (result.address.state) $('#state').val(result.address.state);
                            if (result.address.country) $('#country').val(result.address.country);
                            if (result.address.postcode) $('#postal_code').val(result.address.postcode);
                        }
                        markDirty();
                    } else {
                        $status.text('No results found').show();
                        setTimeout(function() { $status.hide(); }, 3000);
                    }
                },
                error: function() {
                    $status.text('Search failed').show();
                    setTimeout(function() { $status.hide(); }, 3000);
                }
            });
        });

        $('#tkd-location-search').on('keypress', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                $('#tkd-location-search-button').trigger('click');
            }
        });

        map.on('click', function(e) {
            marker.setLatLng(e.latlng);
            $('#latitude').val(e.latlng.lat.toFixed(6));
            $('#longitude').val(e.latlng.lng.toFixed(6));
            markDirty();
            reverseGeocode(e.latlng.lat, e.latlng.lng);
        });

        setTimeout(function() { map.invalidateSize(); }, 200);
    }

    function reverseGeocode(lat, lng) {
        $.ajax({
            url: P.ajax_url,
            type: 'GET',
            data: {
                action: 'turnkeydir_reverse_geocode',
                nonce: $('#nonce').val(),
                lat: lat,
                lng: lng
            },
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data) {
                    var addr = response.data;
                    if (addr.city) $('#city').val(addr.city);
                    if (addr.state) $('#state').val(addr.state);
                    if (addr.country) $('#country').val(addr.country);
                    if (addr.postcode) $('#postal_code').val(addr.postcode);
                    if (addr.road) {
                        var street = addr.road;
                        if (addr.house_number) street = addr.house_number + ' ' + street;
                        $('#address').val(street);
                    }
                }
            }
        });
    }

    // ─── Notices ────────────────────────────────────────────────

    function showMessage(type, message) {
        var $container = $('#tkd-messages');
        var icon = icons[type] || icons.info;

        $container.html(
            '<div class="tkd-el-notice tkd-el-notice-' + type + '">' +
                '<span class="tkd-el-icon tkd-el-notice-icon">' + icon + '</span>' +
                '<span>' + message + '</span>' +
            '</div>'
        );

        if (type === 'success' || type === 'info') {
            setTimeout(function() {
                $container.find('.tkd-el-notice').fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);
        }

        $('html, body').animate({ scrollTop: $container.offset().top - 50 }, 300);
    }

    // ─── Utility ────────────────────────────────────────────────

    function escHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str || ''));
        return div.innerHTML;
    }

})(jQuery);
