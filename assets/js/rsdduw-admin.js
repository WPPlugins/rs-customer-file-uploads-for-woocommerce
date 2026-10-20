jQuery(function($) {
    $(document).on('click', '.rsdduw-save-file-status, .dduw-save-file-status', function() {
        var button = $(this);
        var box = button.closest('.rsdduw-file-workflow, .dduw-file-workflow');
        var message = box.find('.rsdduw-file-status-message, .dduw-file-status-message');

        button.prop('disabled', true);
        message.text('');

        var workflowParams = (typeof rsdduw_admin_workflow !== 'undefined') ? rsdduw_admin_workflow : ((typeof dduw_admin_workflow !== 'undefined') ? dduw_admin_workflow : null);
        if (!workflowParams) {
            button.prop('disabled', false);
            return;
        }

        $.post(workflowParams.ajax_url, {
            action: 'rsdduw_update_file_status',
            nonce: workflowParams.nonce,
            order_id: box.data('order-id'),
            item_id: box.data('item-id'),
            file_index: box.data('file-index'),
            status: box.find('.rsdduw-file-status, .dduw-file-status').val(),
            note: box.find('.rsdduw-file-note, .dduw-file-note').val()
        }).done(function(response) {
            message.text(response.success ? response.data.message : ((response.data && response.data.message) || workflowParams.save_error));
        }).fail(function() {
            message.text(workflowParams.save_error);
        }).always(function() {
            button.prop('disabled', false);
        });
    });
});
