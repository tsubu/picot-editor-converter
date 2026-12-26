/**
 * Picot Editor Converter - クラシックエディタ用
 */
(function ($) {
    'use strict';

    function getEditorContent() {
        var $ta = $('#content');
        if (!$ta.length) return '';
        var editor = typeof tinymce !== 'undefined' && tinymce.get ? tinymce.get('content') : null;
        if (editor && !editor.isHidden()) {
            return editor.getContent();
        }
        return $ta.val() || '';
    }

    function setEditorContent(html) {
        var $ta = $('#content');
        var editor = typeof tinymce !== 'undefined' && tinymce.get ? tinymce.get('content') : null;
        if (editor && !editor.isHidden()) {
            editor.setContent(html);
            editor.save();
        }
        if ($ta.length) {
            $ta.val(html);
        }
    }

    $(document).ready(function () {
        $('#pec-review-rewrite-btn').on('click', function () {
            if (!window.picotEditorConverter || !window.picotEditorConverter.rest_url_review_rewrite) {
                return;
            }
            var content = getEditorContent();
            var additionalPrompt = $('#pec-individual-prompt').val() || '';
            var strings = (window.picotEditorConverter && window.picotEditorConverter.strings) || {};
            var btnText = strings.classic_convert_btn || '';
            var processing = strings.processing || '';
            var successMsg = strings.success || '';
            var errorMsg = strings.error || '';
            var noContent = strings.no_content || '';
            var confirmMsg = strings.confirm_optimization || '';
            var overlay = window.PicotEditorConverterOverlay;

            if (!content || !content.trim()) {
                alert(noContent);
                return;
            }
            if (!confirm(confirmMsg)) {
                return;
            }

            var $btn = $(this);
            var $status = $('#pec-status');
            $btn.prop('disabled', true).text(processing);
            $status.show().css('color', '#666').text(processing);
            if (overlay) {
                overlay.show(processing, strings.overlay_submessage || '');
            }

            $.ajax({
                url: picotEditorConverter.rest_url_review_rewrite,
                type: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ content: content, additional_prompt: additionalPrompt }),
                beforeSend: function (xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', picotEditorConverter.rest_nonce);
                    xhr.setRequestHeader('Content-Type', 'application/json');
                },
                success: function (response) {
                    $btn.prop('disabled', false).text(btnText);
                    if (response.success && response.data && response.data.content) {
                        setEditorContent(response.data.content);
                        $status.css('color', '#00a32a').text(successMsg);
                    } else {
                        $status.css('color', '#d63638').text(errorMsg + (response.message ? ' ' + response.message : ''));
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text(btnText);
                    var msg = errorMsg;
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    } else if (xhr.status === 403) {
                        msg = strings.error_permission || '';
                    } else if (xhr.status === 400) {
                        msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : (strings.error_bad_request || '');
                    }
                    $status.css('color', '#d63638').text(msg);
                },
                complete: function () {
                    if (overlay) {
                        overlay.hide();
                    }
                }
            });
        });
    });
})(jQuery);
