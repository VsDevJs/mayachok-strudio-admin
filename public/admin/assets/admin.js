/* Админка «Маячка»: небольшие улучшения форм. Без внешних зависимостей. */
(function () {
  "use strict";

  // Подтверждение опасных действий (удаление, сброс).
  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }
    var message = form.getAttribute("data-confirm");
    if (message && !window.confirm(message)) {
      event.preventDefault();
      event.stopImmediatePropagation();
    }
  });

  // «Выбрано файлов: N» под множественной загрузкой.
  document.querySelectorAll('input[type="file"][data-files]').forEach(function (input) {
    input.addEventListener("change", function () {
      var label = input.closest("label") || input.parentElement;
      if (!label) {
        return;
      }
      var hint = label.querySelector("[data-files-hint]");
      if (!hint) {
        hint = document.createElement("small");
        hint.setAttribute("data-files-hint", "");
        hint.style.color = "var(--coral-strong)";
        hint.style.fontWeight = "700";
        label.appendChild(hint);
      }
      var count = input.files ? input.files.length : 0;
      hint.textContent = count > 0 ? "Выбрано файлов: " + count : "";
    });
  });

  // В поле одноразового кода — только цифры, максимум 6.
  document.querySelectorAll("input.js-code").forEach(function (input) {
    input.addEventListener("input", function () {
      input.value = input.value.replace(/\D+/g, "").slice(0, 6);
    });
  });

  // Убираем «залипшие» пустые значения в числовых полях порядка.
  document.querySelectorAll('input[type="number"][name="order"]').forEach(function (input) {
    input.addEventListener("blur", function () {
      if (input.value === "" || Number.isNaN(parseInt(input.value, 10))) {
        input.value = "0";
      }
    });
  });

  // Настройки: показать/скрыть секретные поля (токены, SMTP-пароль).
  document.querySelectorAll("[data-toggle-secrets]").forEach(function (button) {
    button.addEventListener("click", function () {
      var scope = button.closest("[data-secrets-scope]") || document;
      var inputs = scope.querySelectorAll("input.js-secret");
      var reveal = button.getAttribute("aria-pressed") !== "true";
      inputs.forEach(function (input) {
        input.type = reveal ? "text" : "password";
      });
      button.setAttribute("aria-pressed", reveal ? "true" : "false");
      button.textContent = reveal ? "Скрыть секреты" : "Показать секреты";
    });
  });

  // Настройки: таймер открытого доступа (15 минут), обновляется раз в 15 секунд.
  var unlockBadge = document.querySelector("[data-settings-unlock]");
  if (unlockBadge) {
    var secondsLeft = parseInt(unlockBadge.getAttribute("data-seconds-left") || "0", 10);
    var timerEl = unlockBadge.querySelector("[data-settings-timer]");
    var unlockTimer = window.setInterval(function () {
      secondsLeft -= 15;
      if (secondsLeft <= 0) {
        unlockBadge.textContent = "Срок доступа истёк — обновите страницу и подтвердите код заново.";
        window.clearInterval(unlockTimer);
        return;
      }
      if (timerEl) {
        timerEl.textContent = String(Math.ceil(secondsLeft / 60));
      }
    }, 15000);
  }

  // Если открыли страницу с якорем #add — раскрываем нужный блок «Добавить».
  if (window.location.hash === "#add") {
    var addBox = document.querySelector("details.add-box");
    if (addBox) {
      addBox.open = true;
      addBox.scrollIntoView({ behavior: "smooth", block: "start" });
    }
  }
})();
