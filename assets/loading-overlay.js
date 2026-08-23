(function (window, document) {
  "use strict";

  var overlayId = "picot-editor-converter-overlay";

  function createElement(tagName, className) {
    var element = document.createElement(tagName);
    element.className = className;
    return element;
  }

  function show(message, submessage) {
    hide(true);

    var overlay = createElement("div", "picot-editor-converter-overlay");
    overlay.id = overlayId;
    overlay.setAttribute("role", "alertdialog");
    overlay.setAttribute("aria-modal", "true");
    overlay.setAttribute("aria-live", "assertive");

    var spinner = createElement("div", "picot-editor-converter-spinner");
    spinner.setAttribute("aria-hidden", "true");
    spinner.appendChild(createElement("span", "picot-editor-converter-spinner-outer"));
    spinner.appendChild(createElement("span", "picot-editor-converter-spinner-inner"));
    spinner.appendChild(createElement("span", "picot-editor-converter-spinner-center"));

    var title = createElement("div", "picot-editor-converter-overlay-title");
    title.textContent = message || "";
    var detail = createElement("div", "picot-editor-converter-overlay-detail");
    detail.textContent = submessage || "";

    overlay.appendChild(spinner);
    overlay.appendChild(title);
    overlay.appendChild(detail);
    document.body.appendChild(overlay);
    document.body.classList.add("picot-editor-converter-is-locked");

    window.setTimeout(function () {
      overlay.classList.add("is-active");
    }, 0);
  }

  function hide(immediate) {
    var overlay = document.getElementById(overlayId);
    if (!overlay) {
      document.body.classList.remove("picot-editor-converter-is-locked");
      return;
    }

    overlay.classList.remove("is-active");
    window.setTimeout(function () {
      if (overlay.parentNode) {
        overlay.parentNode.removeChild(overlay);
      }
      document.body.classList.remove("picot-editor-converter-is-locked");
    }, immediate ? 0 : 300);
  }

  window.PicotEditorConverterOverlay = {
    show: show,
    hide: hide,
  };
})(window, document);
