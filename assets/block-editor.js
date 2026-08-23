/**
 * Picot Editor Converter - ブロックエディタ用
 * aiogemini と同様に右サイドバーの「投稿」タブ内に表示
 */
(function () {
  "use strict";

  if (window.pecSidebarRegistered) return;
  if (
    typeof wp === "undefined" ||
    !wp.plugins ||
    !wp.element ||
    !wp.components ||
    !window.picotEditorConverter
  ) {
    return;
  }
  var editPost = wp.editPost || {};
  var editor = wp.editor || {};
  var PluginDocumentSettingPanel =
    editor.PluginDocumentSettingPanel || editPost.PluginDocumentSettingPanel;
  if (!PluginDocumentSettingPanel || !wp.blocks || !wp.data) {
    return;
  }
  window.pecSidebarRegistered = true;

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var Button = wp.components.Button;
  var TextareaControl = wp.components.TextareaControl;
  var additionalPrompt = "";

  /**
   * HTML を段落・見出し・リスト等の適切なブロックに変換する。
   * wp.blocks.rawHandler（または core/freeform.rawHandler）を使用し、
   * カスタムHTML 1つにせずブロック列で返す。
   */
  function htmlToBlocks(html) {
    if (!html || !html.trim()) return null;
    var blocks = null;
    if (typeof wp.blocks.rawHandler === "function") {
      try {
        blocks = wp.blocks.rawHandler({ HTML: html });
      } catch (e) {}
    }
    if (!blocks || !Array.isArray(blocks) || blocks.length === 0) {
      var freeform = wp.blocks.getBlockType
        ? wp.blocks.getBlockType("core/freeform")
        : null;
      if (freeform && typeof freeform.rawHandler === "function") {
        try {
          blocks = freeform.rawHandler({ HTML: html });
        } catch (e) {}
      }
    }
    if (blocks && Array.isArray(blocks) && blocks.length > 0) {
      return blocks;
    }
    return [wp.blocks.createBlock("core/html", { content: html })];
  }

  /**
   * 最適化済み HTML を常に適切なブロックに変換して本文を置き換える。
   * 本文の最適化・クラシック本文のブロック化・保留済み結果の適用で共通利用。
   */
  function applyRewrittenContentAsBlocks(html) {
    var dispatch = wp.data.dispatch("core/block-editor");
    if (!dispatch) return;
    var newBlocks = htmlToBlocks(html);
    if (newBlocks && newBlocks.length) {
      dispatch.resetBlocks(newBlocks);
    } else {
      dispatch.resetBlocks([
        wp.blocks.createBlock("core/html", { content: html }),
      ]);
    }
  }

  /**
   * 現在の本文をAIで最適化し、結果を段落・見出し・リスト等のブロックに変換して反映する。
   * 本文の最適化・クラシック本文のブロック化の両方で使用。
   */
  function doRewriteAndApplyBlocks() {
    var content = wp.data.select("core/editor").getEditedPostContent();
    var strings =
      (window.picotEditorConverter && window.picotEditorConverter.strings) ||
      {};
    if (!content || !content.trim()) {
      alert(strings.no_content || "");
      return;
    }
    if (
      !confirm(
        strings.block_confirm_optimization || "",
      )
    )
      return;
    var overlay = window.PicotEditorConverterOverlay;
    if (overlay) {
      overlay.show(strings.processing || "", strings.overlay_submessage || "");
    }
    fetch(picotEditorConverter.rest_url_review_rewrite, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": picotEditorConverter.rest_nonce,
      },
      body: JSON.stringify({ content: content, additional_prompt: additionalPrompt }),
    })
      .then(function (res) {
        return res.json().then(function (data) {
          return { ok: res.ok, status: res.status, data: data };
        });
      })
      .then(function (result) {
        if (result.ok && result.data.success && result.data.data && result.data.data.content) {
          applyRewrittenContentAsBlocks(result.data.data.content);
          alert(strings.success || "");
        } else {
          var msg = (result.data && result.data.message) ? result.data.message : (strings.error || "");
          alert(msg);
        }
      })
      .catch(function () {
        alert(strings.error || "");
      })
      .finally(function () {
        if (overlay) {
          overlay.hide();
        }
      });
  }

  window.pecOptimizeNow = function () {
    doRewriteAndApplyBlocks();
  };

  var strings =
    (window.picotEditorConverter && window.picotEditorConverter.strings) ||
    {};

  /** 右サイドバーに表示するパネル（aiogemini と同じ PluginDocumentSettingPanel） */
  var PicotEditorConverterSidebar = function () {
    return el(
      PluginDocumentSettingPanel,
      {
        name: "pec-sidebar",
        title: strings.sidebar_title || "Picot Editor Converter",
        icon: "edit",
        className: "pec-sidebar-panel",
      },
      el(
        "div",
        { style: { marginBottom: "15px" } },
        el(
          "p",
          { style: { marginTop: 0 } },
          strings.sidebar_description || "",
        ),
        el(TextareaControl, {
          label: strings.individual_prompt_label || "",
          help: strings.individual_prompt_help || "",
          onChange: function (value) {
            additionalPrompt = value;
          },
        }),
        el(
          Button,
          {
            isPrimary: true,
            isLarge: true,
            style: { width: "100%", justifyContent: "center" },
            onClick: doRewriteAndApplyBlocks,
          },
          strings.block_convert_btn || "",
        ),
      ),
    );
  };

  wp.plugins.registerPlugin("pec-sidebar-plugin", {
    render: PicotEditorConverterSidebar,
  });

  var appliedPendingRewrite = false;
  function applyPendingBlockRewrite() {
    if (appliedPendingRewrite) return;
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get("pec_convert") !== "1") return;
    var postId = wp.data.select("core/editor").getCurrentPostId();
    if (!postId) return;
    var restUrl = picotEditorConverter.rest_url_get_pending_block_rewrite;
    if (!restUrl) return;
    appliedPendingRewrite = true;
    var url =
      restUrl + (restUrl.indexOf("?") !== -1 ? "&" : "?") + "post_id=" + postId;
    fetch(url, {
      method: "GET",
      headers: { "X-WP-Nonce": picotEditorConverter.rest_nonce },
    })
      .then(function (res) {
        return res.json();
      })
      .then(function (data) {
        if (!data.success || !data.data || !data.data.content) return;
        var html = data.data.content;
        if (!html || !html.trim()) return;
        applyRewrittenContentAsBlocks(html);
        urlParams.delete("pec_convert");
        var newUrl =
          window.location.pathname +
          (urlParams.toString() ? "?" + urlParams.toString() : "");
        if (window.history && window.history.replaceState)
          window.history.replaceState({}, "", newUrl);
      })
      .catch(function () {
        appliedPendingRewrite = false;
      });
  }
  if (wp.data.subscribe) {
    var unsub = wp.data.subscribe(function () {
      if (wp.data.select("core/editor").getCurrentPostId()) {
        unsub();
        setTimeout(applyPendingBlockRewrite, 300);
      }
    });
    setTimeout(applyPendingBlockRewrite, 1000);
  }
})();
