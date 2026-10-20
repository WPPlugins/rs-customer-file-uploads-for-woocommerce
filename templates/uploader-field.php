<?php
if (!defined('ABSPATH')) {
    exit;
}

$rsdduw_options        = isset($options) && is_array($options) ? $options : RSDDUW_Settings::get_options();
$rsdduw_public_options = RSDDUW_Settings::get_public_options($rsdduw_options);
$rsdduw_upload_session = isset($upload_session) && is_array($upload_session) ? $upload_session : array('id' => '', 'token' => '');
$rsdduw_aspect_ratio   = !empty($rsdduw_options['cropper_aspect_ratio']) ? $rsdduw_options['cropper_aspect_ratio'] : '1:1';
$rsdduw_extensions     = array_map('trim', explode(',', $rsdduw_options['allowed_extensions']));
?>
<div class="rsdduw-uploader-container dduw-uploader-container" id="rsdduw-uploader-container" data-options="<?php echo esc_attr(wp_json_encode($rsdduw_public_options)); ?>">
    <label class="rsdduw-uploader-label dduw-uploader-label">
        <?php echo esc_html($rsdduw_options['dropzone_title']); ?>
        <?php if ($rsdduw_options['is_required'] === 'yes'): ?>
            <span class="required" style="color:red;">*</span>
        <?php endif; ?>
    </label>

    <div class="rsdduw-dropzone dduw-dropzone" id="rsdduw-dropzone">
        <input type="file" id="rsdduw-file-input" class="rsdduw-file-input dduw-file-input" <?php echo ($rsdduw_options['enable_multi_file'] === 'yes') ? 'multiple' : ''; ?> accept="<?php echo esc_attr('.' . implode(',.', $rsdduw_extensions)); ?>" />
        
        <div class="rsdduw-dropzone-content dduw-dropzone-content">
            <div class="rsdduw-cloud-icon dduw-cloud-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"></path>
                    <path d="M12 12v9"></path>
                    <path d="m16 16-4-4-4 4"></path>
                </svg>
            </div>
            <h4 class="rsdduw-dz-title dduw-dz-title"><?php echo esc_html($rsdduw_options['dropzone_title']); ?></h4>
            <p class="rsdduw-dz-subtitle dduw-dz-subtitle"><?php echo esc_html($rsdduw_options['dropzone_subtitle']); ?></p>
        </div>

        <div class="rsdduw-progress-container dduw-progress-container" id="rsdduw-progress-container" style="display:none;">
            <div class="rsdduw-progress-bar dduw-progress-bar">
                <div class="rsdduw-progress-fill dduw-progress-fill" id="rsdduw-progress-fill" style="width:0%;"></div>
            </div>
            <span class="rsdduw-progress-text dduw-progress-text" id="rsdduw-progress-text">0%</span>
        </div>
    </div>

    <!-- Upload Queue List -->
    <div class="rsdduw-files-queue dduw-files-queue" id="rsdduw-files-queue"></div>

    <!-- Hidden Input holding JSON file data -->
    <input type="hidden" name="_rsdduw_uploaded_files" id="_rsdduw_uploaded_files" value="" />
</div>

<?php if ($rsdduw_options['enable_cropper'] === 'yes'): ?>
<!-- Image Cropper Modal -->
<div class="rsdduw-modal-overlay dduw-modal-overlay" id="rsdduw-cropper-modal" style="display:none;">
    <div class="rsdduw-modal-card dduw-modal-card">
        <div class="rsdduw-modal-header dduw-modal-header">
            <h3><?php esc_html_e('Crop & Rotate Image', 'rs-customer-file-uploads-for-woocommerce'); ?></h3>
            <button type="button" class="rsdduw-modal-close dduw-modal-close" id="rsdduw-cropper-close">&times;</button>
        </div>
        <div class="rsdduw-modal-body dduw-modal-body">
            <div class="rsdduw-cropper-canvas-wrap dduw-cropper-canvas-wrap">
                <img id="rsdduw-cropper-image" src="" alt="<?php echo esc_attr__('Crop preview', 'rs-customer-file-uploads-for-woocommerce'); ?>" style="max-width:100%; max-height:340px; display:block;" />
            </div>

            <div class="rsdduw-cropper-controls dduw-cropper-controls" style="display:flex; flex-wrap:wrap; gap:8px; justify-content:center; margin-top:10px;">
                <button type="button" class="button button-secondary" id="rsdduw-crop-rotate-left"><?php echo esc_html__('↺ Rotate left', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
                <button type="button" class="button button-secondary" id="rsdduw-crop-rotate-right"><?php echo esc_html__('↻ Rotate right', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
                <button type="button" class="button button-secondary" id="rsdduw-crop-zoom-in"><?php echo esc_html__('🔍 Zoom in', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
                <button type="button" class="button button-secondary" id="rsdduw-crop-zoom-out"><?php echo esc_html__('🔍 Zoom out', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
                <button type="button" class="button button-secondary" id="rsdduw-crop-move-mode"><?php echo esc_html__('🖐️ Pan image', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
                <select id="rsdduw-crop-aspect-ratio" class="button button-secondary" style="height:auto; padding:4px 8px;">
                    <option value="free" <?php selected($rsdduw_aspect_ratio, 'free'); ?>><?php echo esc_html__('Ratio: Free', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="1:1" <?php selected($rsdduw_aspect_ratio, '1:1'); ?>><?php echo esc_html__('Ratio: 1:1 (Square)', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="4:3" <?php selected($rsdduw_aspect_ratio, '4:3'); ?>><?php echo esc_html__('Ratio: 4:3', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="16:9" <?php selected($rsdduw_aspect_ratio, '16:9'); ?>><?php echo esc_html__('Ratio: 16:9', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                </select>
            </div>
        </div>
        <div class="rsdduw-modal-footer dduw-modal-footer">
            <button type="button" class="button button-secondary" id="rsdduw-crop-cancel"><?php esc_html_e('Cancel', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
            <button type="button" class="button button-primary" id="rsdduw-crop-apply"><?php esc_html_e('Apply & Upload', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>

<input type="hidden" name="_rsdduw_product_id" id="_rsdduw_product_id" value="<?php echo esc_attr($product->get_id()); ?>" />
<input type="hidden" name="_rsdduw_upload_session" id="_rsdduw_upload_session" value="<?php echo esc_attr($rsdduw_upload_session['id']); ?>" />
<input type="hidden" name="_rsdduw_upload_token" id="_rsdduw_upload_token" value="<?php echo esc_attr($rsdduw_upload_session['token']); ?>" />
