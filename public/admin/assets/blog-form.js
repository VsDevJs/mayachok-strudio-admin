/* Форма новости: Quill.js, строки загрузки «+ Ещё фото/видео», превью анонса, лимит 50 МБ. */
(function () {
  "use strict";

  var form = document.getElementById("post-form");
  if (!form) {
    return;
  }

  var MAX_BYTES = 50 * 1024 * 1024;
  var TEASER_LENGTH = 220;
  var TELEGRAM_LIMIT = 4000;

  /* ------------------------------------------------------------------ */
  /*  Quill                                                              */
  /* ------------------------------------------------------------------ */

  var editorEl = document.getElementById("editor");
  var hidden = document.getElementById("post-text");
  var quill = null;

  if (editorEl && hidden) {
    if (typeof window.Quill === "function") {
      quill = new window.Quill(editorEl, {
        theme: "snow",
        placeholder: "Текст новости…",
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
      var initial = editorEl.getAttribute("data-initial") || "";
      if (initial !== "") {
        quill.clipboard.dangerouslyPasteHTML(initial);
      }
      form.addEventListener("submit", function () {
        hidden.value = quill.root.innerHTML;
      });
    } else {
      var note = document.createElement("p");
      note.className = "form-hint";
      note.style.marginTop = "8px";
      note.textContent =
        "Визуальный редактор не загрузился (нет доступа к CDN). Текущий текст сохранён без изменений; чтобы отредактировать его, восстановите доступ к cdn.jsdelivr.net и обновите страницу.";
      editorEl.parentElement.appendChild(note);
    }
  }

  /* ------------------------------------------------------------------ */
  /*  Строки загрузки: «+ Ещё фото» / «+ Ещё видео»                      */
  /* ------------------------------------------------------------------ */

  function formatSize(bytes) {
    if (bytes >= 1024 * 1024 * 1024) {
      return (bytes / (1024 * 1024 * 1024)).toFixed(1).replace(".", ",") + " ГБ";
    }
    if (bytes >= 1024 * 1024) {
      return (bytes / (1024 * 1024)).toFixed(1).replace(".", ",") + " МБ";
    }
    if (bytes >= 1024) {
      return Math.round(bytes / 1024) + " КБ";
    }
    return bytes + " Б";
  }

  function setRowMeta(row) {
    var input = row.querySelector("[data-file-input]");
    var meta = row.querySelector("[data-file-meta]");
    if (!input || !meta) {
      return;
    }
    var file = input.files && input.files[0] ? input.files[0] : null;
    meta.classList.remove("is-error");
    if (!file) {
      meta.textContent = "";
      return;
    }
    var max = parseInt(input.getAttribute("data-max-bytes") || String(MAX_BYTES), 10);
    if (file.size > max) {
      meta.textContent = "Файл «" + file.name + "» весит " + formatSize(file.size) + " — больше лимита " + formatSize(max) + ".";
      meta.classList.add("is-error");
    } else {
      meta.textContent = "Выбран файл: " + file.name + " · " + formatSize(file.size);
    }
  }

  function addUploadRow(kind) {
    var container = document.querySelector('[data-upload-rows="' + kind + '"]');
    var template = document.getElementById(kind + "-row-template");
    if (!container || !template) {
      return;
    }
    var index = parseInt(container.getAttribute("data-next-index") || "1", 10);
    container.setAttribute("data-next-index", String(index + 1));
    var html = template.innerHTML.replace(/__INDEX__/g, String(index));
    var wrapper = document.createElement("div");
    wrapper.innerHTML = html.trim();
    var row = wrapper.firstElementChild;
    if (!row) {
      return;
    }
    container.appendChild(row);
    var input = row.querySelector("[data-file-input]");
    if (input) {
      input.focus();
    }
    row.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }

  document.querySelectorAll("[data-upload-add]").forEach(function (button) {
    button.addEventListener("click", function () {
      addUploadRow(button.getAttribute("data-upload-add") || "photo");
    });
  });

  form.addEventListener("click", function (event) {
    var target = event.target instanceof Element ? event.target.closest("[data-upload-remove]") : null;
    if (!target) {
      return;
    }
    event.preventDefault();
    var row = target.closest("[data-upload-row]");
    if (row) {
      row.parentElement.removeChild(row);
    }
    updateUploadTotal();
  });

  form.addEventListener("change", function (event) {
    var input = event.target instanceof Element ? event.target.closest("[data-file-input]") : null;
    if (!input) {
      return;
    }
    var row = input.closest("[data-upload-row]");
    if (row) {
      setRowMeta(row);
    }
    updateUploadTotal();
  });

  var errorBox = form.querySelector("[data-upload-error]");
  function showUploadError(message) {
    if (!errorBox) {
      window.alert(message);
      return;
    }
    errorBox.textContent = message;
    errorBox.hidden = message === "";
    if (message !== "") {
      errorBox.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  }

  function updateUploadTotal() {
    var inputs = form.querySelectorAll("[data-file-input]");
    var total = 0;
    var over = [];
    inputs.forEach(function (input) {
      var file = input.files && input.files[0] ? input.files[0] : null;
      if (!file) {
        return;
      }
      total += file.size;
      var max = parseInt(input.getAttribute("data-max-bytes") || String(MAX_BYTES), 10);
      if (file.size > max) {
        over.push(file.name + " (" + formatSize(file.size) + ")");
      }
    });
    if (over.length > 0) {
      showUploadError("Файл больше допустимых " + formatSize(MAX_BYTES) + ": " + over.join(", ") + ". Уменьшите файл и выберите его снова.");
      return false;
    }
    if (total > MAX_BYTES) {
      showUploadError(
        "Суммарный размер файлов в одной загрузке — " + formatSize(total) + ", это больше лимита " + formatSize(MAX_BYTES) + ". Уменьшите файлы или загрузите их по частям (сохраните новость, затем добавьте ещё)."
      );
      return false;
    }
    showUploadError("");
    return true;
  }

  /* ------------------------------------------------------------------ */
  /*  Соцсети: подсветка выбранных, превью текста, счётчик анонса        */
  /* ------------------------------------------------------------------ */

  var preview = form.querySelector("[data-social-preview]");
  var previewNote = form.querySelector("[data-social-preview-note]");
  var excerpt = document.getElementById("social-excerpt");
  var countEl = form.querySelector("[data-excerpt-count]");
  var titleInput = document.getElementById("post-title");
  var postId = form.getAttribute("data-post-id") || "";
  var postBase = form.getAttribute("data-site-post-base") || "/#news/";

  function plainText() {
    if (quill) {
      return quill.getText().replace(/\s+/g, " ").trim();
    }
    if (hidden && hidden.value) {
      var tmp = document.createElement("div");
      tmp.innerHTML = hidden.value;
      return (tmp.textContent || "").replace(/\s+/g, " ").trim();
    }
    return "";
  }

  /** Обрезка анонса по границе слова — так же, как на сервере. */
  function autoTeaser(text) {
    var chars = Array.from(text);
    if (chars.length <= TEASER_LENGTH) {
      return text;
    }
    var cut = chars.slice(0, TEASER_LENGTH).join("");
    var next = chars[TEASER_LENGTH] || "";
    if (next !== "" && !/\s/.test(next)) {
      var words = cut.split(/\s+/);
      if (words.length > 1) {
        words.pop();
        cut = words.join(" ");
      }
    }
    cut = cut.replace(/[\s,.;:!?—-]+$/u, "");
    return cut + "…";
  }

  function selectedMode() {
    var checked = form.querySelector("[data-social-mode]:checked");
    return checked && checked.value === "full" ? "full" : "announce";
  }

  function selectedNetworks() {
    var names = [];
    form.querySelectorAll("[data-network]").forEach(function (input) {
      if (input.checked) {
        var label = input.closest("label");
        names.push(label ? label.textContent.trim() : input.value);
      }
    });
    return names;
  }

  function updatePreview() {
    var title = (titleInput && titleInput.value ? titleInput.value : "").trim() || "Заголовок новости";
    var body = plainText();
    var manual = excerpt ? excerpt.value.trim() : "";
    var mode = selectedMode();
    var text;
    var note;

    if (mode === "full") {
      text = body || "…";
      note = "Режим «Полная новость»: в соцсети уйдёт весь текст новости (" + Array.from(body).length + " символов) и ссылка.";
    } else {
      if (manual !== "") {
        text = manual;
        note = "Режим «Анонс»: в соцсети уйдёт текст из поля «Текст анонса» (" + Array.from(manual).length + " символов), затем «Читать далее» и ссылка.";
      } else {
        text = autoTeaser(body) || "…";
        note = "Режим «Анонс»: поле анонса пустое, поэтому текст собран автоматически из первых ~" + TEASER_LENGTH + " символов новости.";
      }
      text += "\n\nЧитать далее: __LINK__";
    }

    var linkPart = mode === "full" ? "__LINK__" : "";
    void linkPart;
    var url = postBase + (postId ? encodeURIComponent(postId) : "…");
    var composed;
    if (mode === "announce") {
      composed = title + "\n\n" + text.replace("__LINK__", url);
    } else {
      composed = title + "\n\n" + text + "\n\n" + url;
    }

    var length = Array.from(composed).length;
    var networks = selectedNetworks();
    if (networks.length === 0) {
      note += " Соцсети не отмечены — рассылки при сохранении не будет.";
    } else {
      note += " Сети: " + networks.join(", ") + ".";
    }
    if (!postId) {
      note += " Точная ссылка появится после первого сохранения.";
    }
    if (length > TELEGRAM_LIMIT) {
      note += " Текст длиннее " + TELEGRAM_LIMIT + " символов — Telegram получит сокращённую версию.";
    }

    if (preview) {
      preview.textContent = composed;
    }
    if (previewNote) {
      previewNote.textContent = note;
    }
  }

  function updateCounter() {
    if (!excerpt || !countEl) {
      return;
    }
    countEl.textContent = String(Array.from(excerpt.value).length);
  }

  form.addEventListener("input", function (event) {
    var target = event.target;
    if (target === excerpt) {
      updateCounter();
    }
    if (target === excerpt || target === titleInput) {
      updatePreview();
    }
  });

  form.addEventListener("change", function (event) {
    var target = event.target;
    if (target instanceof Element && target.matches("[data-social-mode]")) {
      updatePreview();
    }
    if (target instanceof Element && target.matches("[data-network]")) {
      var option = target.closest("[data-net-option]");
      if (option) {
        option.classList.toggle("is-checked", target.checked);
      }
      updatePreview();
    }
  });

  if (quill) {
    quill.on("text-change", function () {
      updatePreview();
    });
  }

  /* ------------------------------------------------------------------ */
  /*  Отправка формы: проверка 50 МБ                                     */
  /* ------------------------------------------------------------------ */

  form.addEventListener("submit", function (event) {
    if (!updateUploadTotal()) {
      event.preventDefault();
      event.stopImmediatePropagation();
      return;
    }
    if (hidden && quill) {
      hidden.value = quill.root.innerHTML;
    }
  });

  updateCounter();
  updatePreview();
  form.querySelectorAll("[data-upload-row]").forEach(setRowMeta);
  if (window.location.hash === "#add") {
    var zone = form.querySelector(".upload-zone");
    if (zone) {
      zone.scrollIntoView({ behavior: "smooth", block: "start" });
    }
  }
})();
