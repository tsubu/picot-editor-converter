/**
 * Picot Editor Converter - settings page
 */
(function ($) {
  "use strict";

  $(function () {
    if (!window.picotEditorConverterSettings) {
      return;
    }

    var settings = window.picotEditorConverterSettings;
    var allModels = settings.models || {};
    var recommendedTpl = settings.strings.recommendedTpl || "";

    function filterModels(provider) {
      var filtered = {};
      var prefix = provider + "/";
      $.each(allModels, function (id, name) {
        if (String(id).indexOf(prefix) === 0) {
          filtered[id] = name;
        }
      });
      return filtered;
    }

    function getRecommendedLabel(models, provider) {
      var needle = "";
      if (provider === "openai") {
        needle = "-mini";
      } else if (provider === "google") {
        needle = "-lite";
      } else if (provider === "anthropic") {
        needle = "haiku";
      }
      var fallback = "";
      var recommended = "";
      $.each(models || {}, function (id, label) {
        if (!fallback) {
          fallback = label;
        }
        if (!recommended && needle) {
          var haystack = (String(id) + " " + String(label)).toLowerCase();
          if (haystack.indexOf(needle) !== -1) {
            recommended = label;
          }
        }
      });
      return recommended || fallback;
    }

    function fillModelSelect(provider, preferred) {
      var models = filterModels(provider);
      var $sel = $("#pec_model");
      var current = preferred || $sel.val();
      $sel.empty();
      if ($.isEmptyObject(models)) {
        $sel.append(
          $("<option>")
            .val("")
            .text(settings.strings.noModels || "")
        );
        $("#pec_recommended_model").hide().empty();
        return;
      }
      $.each(models, function (id, name) {
        $sel.append($("<option>").attr("value", id).text(name));
      });
      if ($sel.find('option[value="' + current + '"]').length) {
        $sel.val(current);
      }
      var recommendedLabel = getRecommendedLabel(models, provider);
      var html = recommendedTpl.replace("%s", "<strong></strong>");
      $("#pec_recommended_model")
        .html(html)
        .find("strong")
        .text(recommendedLabel)
        .end()
        .show();
    }

    $("#pec_provider").on("change", function () {
      fillModelSelect($(this).val());
    });

    $("#pec_fetch_models").on("click", function () {
      var $btn = $(this),
        $status = $("#pec_fetch_status");
      $btn.prop("disabled", true);
      $status.text(settings.strings.fetching || "");
      $.ajax({
        url: settings.restUrlModels,
        type: "POST",
        beforeSend: function (xhr) {
          xhr.setRequestHeader("X-WP-Nonce", settings.restNonce);
        },
        success: function (res) {
          if (res.success && res.data && typeof res.data === "object") {
            allModels = res.data;
            fillModelSelect($("#pec_provider").val(), $("#pec_model").val());
            $status.text(settings.strings.done || "");
          } else {
            $status.text(settings.strings.error || "");
          }
        },
        error: function (xhr) {
          var msg = settings.strings.error || "";
          if (xhr.responseJSON && xhr.responseJSON.message) {
            msg = xhr.responseJSON.message;
          }
          $status.text(msg);
        },
        complete: function () {
          $btn.prop("disabled", false);
        },
      });
    });
  });
})(jQuery);
