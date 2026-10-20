/* Front-end Drag & Drop File Upload Engine */
jQuery(document).ready(function($) {
    var $container = $('#rsdduw-uploader-container, #dduw-uploader-container');
    if (!$container.length) return;

    window.rsdduw_params = window.rsdduw_params || window.dduw_params || {};
    window.dduw_params = window.rsdduw_params;
    if ($container.data('options')) {
        window.dduw_params.options = $container.data('options');
    }

    var $dropzone      = $('#rsdduw-dropzone, #dduw-dropzone');
    var $fileInput     = $('#rsdduw-file-input, #dduw-file-input');
    var $progressBar   = $('#rsdduw-progress-container, #dduw-progress-container');
    var $progressFill  = $('#rsdduw-progress-fill, #dduw-progress-fill');
    var $progressText  = $('#rsdduw-progress-text, #dduw-progress-text');
    var $queue         = $('#rsdduw-files-queue, #dduw-files-queue');
    var $hiddenInput   = $('#_rsdduw_uploaded_files, #_dduw_uploaded_files');
    var $addToCartBtn  = $('form.cart').find('.single_add_to_cart_button');

    var uploadedFiles   = [];
    var activeUploads   = 0;
    var cropperInstance = null;
    var pendingCropFile = null;
    var pendingCropFiles = [];
    var pendingUploadFiles = [];
    var uploadWorkerActive = false;

    function parseAspectRatio(str) {

        if (str === '1:1') return 1;
        if (str === '4:3') return 4 / 3;
        if (str === '16:9') return 16 / 9;
        return NaN; // Free
    }

    function getCropperConstructor() {
        if (typeof window.Cropper === 'function') {
            return window.Cropper;
        }
        if (window.Cropper && typeof window.Cropper.Cropper === 'function') {
            return window.Cropper.Cropper;
        }
        if (window.Cropper && typeof window.Cropper.default === 'function') {
            return window.Cropper.default;
        }
        return null;
    }

    function openCropper(file) {
        pendingCropFile = file;
        var reader = new FileReader();
        reader.onload = function(e) {
            var $img = $('#rsdduw-cropper-image, #dduw-cropper-image');

            if (cropperInstance) {
                cropperInstance.destroy();
                cropperInstance = null;
            }

            $('#rsdduw-cropper-modal, #dduw-cropper-modal').fadeIn(200);

            $img.off('load').on('load', function() {
                if (cropperInstance) {
                    cropperInstance.destroy();
                    cropperInstance = null;
                }

                var selectedRatioStr = $('#rsdduw-crop-aspect-ratio, #dduw-crop-aspect-ratio').val() || '1:1';
                var initialAspectRatio = parseAspectRatio(selectedRatioStr);

                var CropperClass = getCropperConstructor();
                if (CropperClass) {
                    cropperInstance = new CropperClass($img[0], {
                        aspectRatio: initialAspectRatio,
                        viewMode: 1,
                        dragMode: 'move',
                        autoCropArea: 0.85,
                        restore: false,
                        guides: true,
                        center: true,
                        highlight: true,
                        cropBoxMovable: true,
                        cropBoxResizable: true,
                        toggleDragModeOnDblclick: true
                    });

                    // In Cropper v2, selection is ready after a microtask
                    setTimeout(function() {
                        if (cropperInstance && typeof cropperInstance.getCropperSelection === 'function') {
                            var selection = cropperInstance.getCropperSelection();
                            if (selection && !isNaN(initialAspectRatio)) {
                                selection.aspectRatio = initialAspectRatio;
                            }
                        }
                    }, 50);
                }
            });

            $img.attr('src', e.target.result);
        };
        reader.readAsDataURL(file);
    }


    // Drag and Drop Events
    $dropzone.on('dragover dragenter', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.addClass('dduw-dragover');
    });

    $dropzone.on('dragleave drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.removeClass('dduw-dragover');
    });

    $dropzone.on('drop', function(e) {
        var files = e.originalEvent.dataTransfer.files;
        if (files && files.length) {
            handleFiles(files);
        }
    });

    $fileInput.on('change', function() {
        if (this.files && this.files.length) {
            handleFiles(this.files);
            $(this).val('');
        }
    });

    function handleFiles(files) {
        var opts = dduw_params.options;
        var maxFiles = parseInt(opts.max_files, 10) || 5;
        var maxBytes = (parseInt(opts.max_file_size_mb, 10) || 32) * 1024 * 1024;
        var allowed = (opts.allowed_extensions || '').toLowerCase().split(',').map(function(ext) {
            return ext.trim().replace(/^\./, '');
        });

        if (opts.enable_multi_file !== 'yes' && files.length > 1) {
            alert(dduw_params.i18n.maximum_files.replace('%d', '1'));
            return;
        }

        for (var i = 0; i < files.length; i++) {
            if (uploadedFiles.length + pendingUploadFiles.length + (uploadWorkerActive ? 1 : 0) + pendingCropFiles.length + (pendingCropFile ? 1 : 0) >= maxFiles) {
                alert(dduw_params.i18n.maximum_files.replace('%d', maxFiles));
                break;
            }

            var file = files[i];
            var extension = file.name.indexOf('.') >= 0 ? file.name.split('.').pop().toLowerCase() : '';
            if (allowed.indexOf(extension) === -1) {
                alert(dduw_params.i18n.invalid_type);
                continue;
            }
            if (file.size > maxBytes && !(opts.enable_cropper === 'yes' && file.type.indexOf('image/') === 0)) {
                alert(dduw_params.i18n.file_too_large);
                continue;
            }
            var isImage = file.type.indexOf('image/') === 0;

            if (opts.enable_cropper === 'yes' && isImage && typeof Cropper !== 'undefined') {
                if (pendingCropFile || cropperInstance) {
                    pendingCropFiles.push(file);
                } else {
                    openCropper(file);
                }
            } else {
                queueUpload(file);
            }
        }
    }

    function openNextQueuedCrop() {
        if (!pendingCropFile && pendingCropFiles.length) {
            openCropper(pendingCropFiles.shift());
        }
    }

    // Cropper Controls
    $('#rsdduw-crop-rotate-left, #dduw-crop-rotate-left').on('click', function() {
        if (!cropperInstance) return;
        if (typeof cropperInstance.getCropperImage === 'function') {
            var img = cropperInstance.getCropperImage();
            if (img && typeof img.$rotate === 'function') img.$rotate(-90);
        } else if (typeof cropperInstance.rotate === 'function') {
            cropperInstance.rotate(-90);
        }
    });

    $('#rsdduw-crop-rotate-right, #dduw-crop-rotate-right').on('click', function() {
        if (!cropperInstance) return;
        if (typeof cropperInstance.getCropperImage === 'function') {
            var img = cropperInstance.getCropperImage();
            if (img && typeof img.$rotate === 'function') img.$rotate(90);
        } else if (typeof cropperInstance.rotate === 'function') {
            cropperInstance.rotate(90);
        }
    });

    $('#rsdduw-crop-zoom-in, #dduw-crop-zoom-in').on('click', function() {
        if (!cropperInstance) return;
        if (typeof cropperInstance.getCropperImage === 'function') {
            var img = cropperInstance.getCropperImage();
            if (img && typeof img.$zoom === 'function') img.$zoom(0.15);
        } else if (typeof cropperInstance.zoom === 'function') {
            cropperInstance.zoom(0.15);
        }
    });

    $('#rsdduw-crop-zoom-out, #dduw-crop-zoom-out').on('click', function() {
        if (!cropperInstance) return;
        if (typeof cropperInstance.getCropperImage === 'function') {
            var img = cropperInstance.getCropperImage();
            if (img && typeof img.$zoom === 'function') img.$zoom(-0.15);
        } else if (typeof cropperInstance.zoom === 'function') {
            cropperInstance.zoom(-0.15);
        }
    });

    $('#rsdduw-crop-move-mode, #dduw-crop-move-mode').on('click', function() {
        if (!cropperInstance) return;
        if (typeof cropperInstance.getCropperImage === 'function') {
            var img = cropperInstance.getCropperImage();
            if (img) {
                img.translatable = !img.translatable;
                $(this).text(img.translatable ? dduw_params.i18n.pan_image : dduw_params.i18n.draw_box);
            }
        } else if (typeof cropperInstance.setDragMode === 'function') {
            var currentMode = cropperInstance.options.dragMode;
            if (currentMode === 'move') {
                cropperInstance.setDragMode('crop');
                $(this).text(dduw_params.i18n.draw_box);
            } else {
                cropperInstance.setDragMode('move');
                $(this).text(dduw_params.i18n.pan_image);
            }
        }
    });


    $('#rsdduw-crop-aspect-ratio, #dduw-crop-aspect-ratio').on('change', function() {
        if (!cropperInstance) return;
        var ratio = parseAspectRatio($(this).val());
        if (typeof cropperInstance.getCropperSelection === 'function') {
            var selection = cropperInstance.getCropperSelection();
            if (selection) {
                selection.aspectRatio = ratio;
            }
        } else if (typeof cropperInstance.setAspectRatio === 'function') {
            cropperInstance.setAspectRatio(ratio);
        }
    });

    $('#dduw-cropper-close, #dduw-crop-cancel').on('click', function() {
        $('#rsdduw-cropper-modal, #dduw-cropper-modal').fadeOut(200);
        if (cropperInstance) {
            cropperInstance.destroy();
            cropperInstance = null;
        }
        pendingCropFile = null;
        openNextQueuedCrop();
    });

    $('#rsdduw-crop-apply, #dduw-crop-apply').on('click', function() {
        if (cropperInstance && pendingCropFile) {
            var opts = (dduw_params && dduw_params.options) ? dduw_params.options : {};
            var maxW = parseInt(opts.cropper_max_width, 10) || 2048;
            var maxH = parseInt(opts.cropper_max_height, 10) || 2048;
            var mime = opts.cropper_output_format || 'image/jpeg';
            var qual = parseFloat(opts.cropper_quality) || 0.90;
            var allowed = (opts.allowed_extensions || '').toLowerCase().split(',').map(function(ext) {
                return ext.trim().replace(/^\./, '');
            });
            var outputExt = mime === 'image/webp' ? 'webp' : (mime === 'image/png' ? 'png' : 'jpg');
            if (allowed.indexOf(outputExt) === -1) {
                var originalExt = pendingCropFile.name.indexOf('.') >= 0 ? pendingCropFile.name.split('.').pop().toLowerCase() : '';
                if (allowed.indexOf(originalExt) !== -1) {
                    outputExt = originalExt;
                    mime = outputExt === 'png' ? 'image/png' : (outputExt === 'webp' ? 'image/webp' : 'image/jpeg');
                }
            }

            var handleCanvasExport = function(canvas) {
                if (!canvas) {
                    alert(dduw_params.i18n.upload_failed);
                    return;
                }
                canvas.toBlob(function(croppedBlob) {
                    if (!croppedBlob) {
                        alert(dduw_params.i18n.upload_failed);
                        return;
                    }
                    $('#rsdduw-cropper-modal, #dduw-cropper-modal').fadeOut(200);
                    var originalName = pendingCropFile.name;
                    var newName = originalName.replace(/\.[^/.]+$/, "") + "." + outputExt;
                    var croppedFile = new File([croppedBlob], newName, { type: mime });
                    
                    if (cropperInstance) {
                        cropperInstance.destroy();
                        cropperInstance = null;
                    }
                    pendingCropFile = null;
                    queueUpload(croppedFile);
                    openNextQueuedCrop();
                }, mime, qual);
            };

            var selection = typeof cropperInstance.getCropperSelection === 'function' ? cropperInstance.getCropperSelection() : null;
            if (selection && typeof selection.$toCanvas === 'function') {
                var canvasOpts = {};
                if (maxW > 0) canvasOpts.width = Math.min(selection.offsetWidth || maxW, maxW);
                if (maxH > 0) canvasOpts.height = Math.min(selection.offsetHeight || maxH, maxH);
                selection.$toCanvas(canvasOpts).then(handleCanvasExport).catch(function(err) {
                    console.error('Cropper export error:', err);
                    alert(dduw_params.i18n.upload_failed);
                });
            } else if (typeof cropperInstance.getCroppedCanvas === 'function') {
                var canvas = cropperInstance.getCroppedCanvas({
                    maxWidth: maxW,
                    maxHeight: maxH,
                    imageSmoothingEnabled: true,
                    imageSmoothingQuality: 'high'
                });
                handleCanvasExport(canvas);
            }
        }
    });




    // Upload Engine (Supports single & chunked)
    function queueUpload(file) {
        pendingUploadFiles.push(file);
        processUploadQueue();
    }

    function processUploadQueue() {
        if (uploadWorkerActive || !pendingUploadFiles.length) {
            return;
        }
        uploadWorkerActive = true;
        uploadFile(pendingUploadFiles.shift(), function() {
            uploadWorkerActive = false;
            processUploadQueue();
        });
    }

    function uploadFile(file, done) {
        done = done || function() {};
        var opts = dduw_params.options;
        var chunkSize = (parseInt(opts.chunk_size_mb, 10) || 2) * 1024 * 1024;
        var enableChunking = opts.enable_chunking === 'yes' && file.size > chunkSize;

        lockAddToCart(true);
        $progressBar.show();
        updateProgress(0);

        if (enableChunking) {
            uploadChunked(file, chunkSize, done);
        } else {
            uploadSingle(file, done);
        }
    }

    function uploadSingle(file, done) {
        var formData = new FormData();
        formData.append('action', 'rsdduw_upload_file');
        formData.append('nonce', dduw_params.nonce);
        appendUploadContext(formData);
        formData.append('file', file);

        $.ajax({
            url: dduw_params.ajax_url,
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            xhr: function() {
                var xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        var percent = Math.round((e.loaded / e.total) * 100);
                        updateProgress(percent);
                    }
                }, false);
                return xhr;
            },
            success: function(res) {
                $progressBar.hide();
                lockAddToCart(false);
                if (res.success) {
                    if (res.data && res.data.session_id && res.data.session_token) {
                        $('#_rsdduw_upload_session, #_dduw_upload_session').val(res.data.session_id);
                        $('#_rsdduw_upload_token, #_dduw_upload_token').val(res.data.session_token);
                    }
                    addFileToQueue(res.data);
                } else {
                    alert((res.data && res.data.message) || dduw_params.i18n.upload_failed);
                }
                done();
            },
            error: function() {
                $progressBar.hide();
                lockAddToCart(false);
                alert(dduw_params.i18n.request_failed);
                done();
            }
        });
    }

    function uploadChunked(file, chunkSize, done) {
        var totalChunks = Math.ceil(file.size / chunkSize);
        var fileId = '';
        var chunkIndex = 0;
        var retryCount = 0;
        var maxRetries = 3;

        function sendNextChunk() {
            var start = chunkIndex * chunkSize;
            var end = Math.min(start + chunkSize, file.size);
            var chunkBlob = file.slice(start, end);

            var formData = new FormData();
            formData.append('action', 'rsdduw_upload_file');
            formData.append('nonce', dduw_params.nonce);
            appendUploadContext(formData);
            formData.append('chunk', chunkBlob, file.name);
            formData.append('is_chunked', '1');
            formData.append('chunk_index', chunkIndex);
            formData.append('total_chunks', totalChunks);
            formData.append('file_id', fileId);
            formData.append('file_name', file.name);

            $.ajax({
                url: dduw_params.ajax_url,
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                success: function(res) {
                    if (res.success) {
                        retryCount = 0; // reset on success
                        if (res.data && res.data.session_id && res.data.session_token) {
                            $('#_rsdduw_upload_session, #_dduw_upload_session').val(res.data.session_id);
                            $('#_rsdduw_upload_token, #_dduw_upload_token').val(res.data.session_token);
                        }
                        if (res.data && res.data.file_id) {
                            fileId = res.data.file_id;
                        }
                        chunkIndex++;
                        var percent = Math.round((chunkIndex / totalChunks) * 100);
                        updateProgress(percent);

                        if (chunkIndex < totalChunks) {
                            sendNextChunk();
                        } else {
                            $progressBar.hide();
                            lockAddToCart(false);
                            addFileToQueue(res.data);
                            done();
                        }
                    } else {
                        if (retryCount < maxRetries) {
                            retryCount++;
                            var delay = Math.pow(2, retryCount) * 500;
                            var currentPct = Math.round((chunkIndex / totalChunks) * 100);
                            $progressText.text(currentPct + '% (' + (dduw_params.i18n.retrying || 'Retrying...') + ' ' + retryCount + '/' + maxRetries + ')');
                            setTimeout(sendNextChunk, delay);
                        } else {
                            $progressBar.hide();
                            lockAddToCart(false);
                            alert((res.data && res.data.message) || dduw_params.i18n.chunk_failed);
                            done();
                        }
                    }
                },
                error: function() {
                    if (retryCount < maxRetries) {
                        retryCount++;
                        var delay = Math.pow(2, retryCount) * 500;
                        var currentPct = Math.round((chunkIndex / totalChunks) * 100);
                        $progressText.text(currentPct + '% (' + (dduw_params.i18n.retrying || 'Retrying...') + ' ' + retryCount + '/' + maxRetries + ')');
                        setTimeout(sendNextChunk, delay);
                    } else {
                        $progressBar.hide();
                        lockAddToCart(false);
                        alert(dduw_params.i18n.request_failed);
                        done();
                    }
                }
            });
        }

        sendNextChunk();
    }

    function updateProgress(percent) {
        $progressFill.css('width', percent + '%');
        $progressText.text(percent + '%');
    }

    function lockAddToCart(lock) {
        if (lock) {
            activeUploads++;
            $addToCartBtn.prop('disabled', true).addClass('disabled');
        } else {
            activeUploads = Math.max(0, activeUploads - 1);
            if (activeUploads === 0) {
                $addToCartBtn.prop('disabled', false).removeClass('disabled');
            }
        }
    }

    function addFileToQueue(fileData) {
        uploadedFiles.push(fileData);
        updateHiddenInput();

        var ext = fileData.original_name.split('.').pop().toLowerCase();
        var iconHtml = fileData.is_image ?
            '<img src="' + fileData.file_url + '" class="dduw-thumb" />' :
            '<div class="dduw-file-icon">' + ext + '</div>';

        var itemHtml = '<div class="dduw-queue-item" data-temp="' + fileData.temp_filename + '">' +
            '<div class="dduw-queue-left">' +
                iconHtml +
                '<div class="dduw-file-details">' +
                    '<span class="dduw-file-name">' + escapeHtml(fileData.original_name) + '</span>' +
                    '<span class="dduw-file-size">' + (fileData.size_formatted || dduw_params.i18n.uploaded) + ' ✓</span>' +
                '</div>' +
            '</div>' +
            '<button type="button" class="dduw-remove-btn">&times;</button>' +
        '</div>';

        $queue.append(itemHtml);
    }

    var currentVariationId = 0;

    // Listen to WooCommerce Variation Switching
    $(document).on('found_variation', 'form.variations_form', function(e, variation) {
        if (!variation) return;
        currentVariationId = variation.variation_id || 0;

        if (variation.dduw_options) {
            var varOpts = variation.dduw_options;
            if (varOpts.is_enabled === false) {
                $container.slideUp(200);
            } else {
                $container.slideDown(200);
                if (varOpts.is_required) {
                    $container.find('.dduw-uploader-label .required').show();
                } else if (!dduw_params.options || dduw_params.options.is_required !== 'yes') {
                    $container.find('.dduw-uploader-label .required').hide();
                }
            }
        }
    });

    $(document).on('reset_data', 'form.variations_form', function() {
        currentVariationId = 0;
        $container.slideDown(200);
    });

    $queue.on('click', '.dduw-remove-btn', function() {
        var $item = $(this).closest('.dduw-queue-item');
        var tempFilename = $item.data('temp');

        $item.fadeOut(200, function() {
            $item.remove();
        });

        uploadedFiles = uploadedFiles.filter(function(f) {
            return f.temp_filename !== tempFilename;
        });
        updateHiddenInput();

        // AJAX cleanup temp file
        $.post(dduw_params.ajax_url, {
            action: 'rsdduw_delete_temp_file',
            nonce: dduw_params.nonce,
            upload_session_id: $('#_rsdduw_upload_session, #_dduw_upload_session').val(),
            upload_session_token: $('#_rsdduw_upload_token, #_dduw_upload_token').val(),
            temp_filename: tempFilename
        });
    });

    function updateHiddenInput() {
        $hiddenInput.val(JSON.stringify(uploadedFiles));
    }

    function appendUploadContext(formData) {
        formData.append('product_id', $('#_rsdduw_product_id, #_dduw_product_id').val() || '0');
        if (currentVariationId) {
            formData.append('variation_id', currentVariationId);
        }
        formData.append('upload_session_id', $('#_rsdduw_upload_session, #_dduw_upload_session').val() || '');
        formData.append('upload_session_token', $('#_rsdduw_upload_token, #_dduw_upload_token').val() || '');
    }

    function escapeHtml(text) {
        return $('<div>').text(text).html();
    }
});

// Customer Account Page: Replacement Upload Handler
jQuery(document).ready(function($) {
    $(document).on('change', '.rsdduw-customer-replace-input, .dduw-customer-replace-input', function() {
        var $input = $(this);
        var file = this.files && this.files[0];
        if (!file) return;

        var orderId = $input.data('order-id');
        var itemId = $input.data('item-id');
        var fileIndex = $input.data('file-index');
        var nonce = $input.data('nonce');
        var $row = $input.closest('.dduw-customer-file-row');
        var $statusText = $row.find('.dduw-customer-replace-status');
        var $statusTag = $row.find('.dduw-customer-file-status-tag');
        var $btn = $input.closest('.dduw-customer-replace-btn');

        var formData = new FormData();
        formData.append('action', 'rsdduw_customer_replace_file');
        formData.append('nonce', nonce);
        formData.append('order_id', orderId);
        formData.append('item_id', itemId);
        formData.append('file_index', fileIndex);
        formData.append('file', file);

        $btn.prop('disabled', true).css('opacity', '0.6');
        $statusText.text((dduw_params && dduw_params.i18n && dduw_params.i18n.replacing) || 'Uploading replacement...');

        $.ajax({
            url: (dduw_params && dduw_params.ajax_url) || '/wp-admin/admin-ajax.php',
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            success: function(res) {
                $btn.prop('disabled', false).css('opacity', '1');
                if (res.success) {
                    $statusText.text(res.data.message || ((dduw_params && dduw_params.i18n && dduw_params.i18n.replace_success) || 'Replacement uploaded!'));
                    if (res.data.status_label) {
                        $statusTag.text(res.data.status_label).css('color', '#2563eb');
                    }
                    if (res.data.original_name) {
                        $row.find('.dduw-customer-file-title').text(res.data.original_name);
                    }
                    setTimeout(function() {
                        $input.closest('.dduw-customer-replace-wrap').fadeOut(300);
                    }, 2500);
                } else {
                    $statusText.text((res.data && res.data.message) || ((dduw_params && dduw_params.i18n && dduw_params.i18n.replace_error) || 'Upload failed'));
                }
            },
            error: function() {
                $btn.prop('disabled', false).css('opacity', '1');
                $statusText.text((dduw_params && dduw_params.i18n && dduw_params.i18n.replace_error) || 'Upload request failed');
            }
        });
    });
});
