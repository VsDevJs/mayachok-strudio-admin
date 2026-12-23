/* Визуальный редактор Quill для полей [data-rich-text] (описание товара, письмо рассылки). */
(function () {
  "use strict";

  var blocks = document.querySelectorAll("[data-rich-text]");
  if (!blocks.length) {
    return;
  }

  var hasQuill = typeof window.Quill === "function";

  blocks.forEach(function (block) {
    var editorEl = block.querySelector(".rich-editor");
    var hidden = block.querySelector('input[type="hidden"]');
    var form = block.closest("form");
    if (!editorEl || !hidden) {
      return;
    }

    if (!hasQuill) {
      var note = document.createElement("p");
      note.className = "form-hint";
      note.style.marginTop = "8px";
      note.textContent =
        "Визуальный редактор не загрузился (нет доступа к CDN). Текст сохранён без изменений; чтобы отредактировать его, восстановите доступ к cdn.jsdelivr.net и обновите страницу.";
      editorEl.parentElement.appendChild(note);
      return;
    }

    var quill = new window.Quill(editorEl, {
      theme: "snow",
      placeholder: editorEl.getAttribute("data-placeholder") || "Текст…",
      modules: {
        toolbar: [
          [{ header: [2, 3, false] }],
          ["bold", "italic", "underline", "strike"],
          [{ list: "ordered" }, { list: "bullet" }],
          ["blockquote", "link"],
          [{ align: [] }],
          ["clean"],
        ],
      },
    });

    var initial = editorEl.getAttribute("data-initial") || hidden.value || "";
    if (initial !== "") {
      quill.clipboard.dangerouslyPasteHTML(initial);
    }

    quill.on("text-change", function () {
      hidden.value = quill.root.innerHTML;
    });

    if (form) {
      form.addEventListener("submit", function () {
        hidden.value = quill.root.innerHTML;
      });
    }
  });
})();
