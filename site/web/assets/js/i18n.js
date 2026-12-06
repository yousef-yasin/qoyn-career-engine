let MESSAGES = {};

function getCurrentLang() {
  const lang = localStorage.getItem("lang");

  if (lang === "ar" || lang === "en") {
    return lang;
  }

  return "ar";
}

async function loadTranslations(lang) {
  const safeLang = (lang === "ar" || lang === "en") ? lang : "ar";
  const res = await fetch("assets/locales/" + safeLang + ".json");

  if (!res.ok) {
    throw new Error("Translation file not found: " + safeLang);
  }

  MESSAGES = await res.json();
}

function t(key) {
  // Admin CMS override (site_content table) takes precedence over the
  // static locale file when a page defines one for this key -- absent on
  // every page that doesn't opt in, so behavior elsewhere is unchanged.
  if (window.QOYN_CONTENT_OVERRIDES && Object.prototype.hasOwnProperty.call(window.QOYN_CONTENT_OVERRIDES, key)) {
    return window.QOYN_CONTENT_OVERRIDES[key];
  }
  return MESSAGES[key] || key;
}

function setDocumentLanguage(lang) {
  document.documentElement.lang = lang;
  document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
}

function applyTranslations() {
  document.querySelectorAll("[data-i18n]").forEach(el => {
    const key = el.dataset.i18n;
    const value = t(key);

    if (el.dataset.i18nHtml === "true") {
      el.innerHTML = value.replace(/\n/g, "<br>");
    } else {
      el.textContent = value;
    }
  });

  document.querySelectorAll("[data-i18n-placeholder]").forEach(el => {
    const key = el.dataset.i18nPlaceholder;
    el.placeholder = t(key);
  });

  document.querySelectorAll("[data-i18n-title]").forEach(el => {
    const key = el.dataset.i18nTitle;
    el.title = t(key);
  });

  const titleEl = document.querySelector("title[data-i18n]");
  if (titleEl) {
    document.title = t(titleEl.dataset.i18n);
  }
}

async function setLanguage(lang) {
  localStorage.setItem("lang", lang);
  await loadTranslations(lang);
  setDocumentLanguage(lang);
  applyTranslations();
if (typeof loadTasks === "function") {
  await loadTasks();
}
  document.dispatchEvent(new CustomEvent("languageChanged", {
    detail: { lang }
  }));
}

// Resolves once the first locale file has loaded and the static [data-i18n]
// text has been translated, or once loading has failed (then t() returns keys,
// so callers should fall back to their own default text). Pages that build
// translated HTML from script await this instead of racing the locale fetch.
let resolveQoyneI18nReady;
window.qoyneI18nReady = new Promise(resolve => { resolveQoyneI18nReady = resolve; });

document.addEventListener("DOMContentLoaded", async () => {
  const lang = getCurrentLang();
  try {
    await loadTranslations(lang);
  } catch (err) {
    resolveQoyneI18nReady({ lang, ok: false });
    throw err;
  }
  setDocumentLanguage(lang);
  applyTranslations();
  resolveQoyneI18nReady({ lang, ok: true });

  const dropdown = document.getElementById("langDropdown");
  const trigger = document.getElementById("langTrigger");
  const currentLangText = document.getElementById("currentLangText");
  const options = document.querySelectorAll(".lang-option");

  if (dropdown && trigger && currentLangText && options.length) {
    currentLangText.textContent = lang === "ar" ? "العربية" : "English";

    options.forEach(option => {
      option.classList.toggle("active", option.dataset.lang === lang);

      option.addEventListener("click", async function () {
        const selectedLang = this.dataset.lang;
        await setLanguage(selectedLang);

        currentLangText.textContent = selectedLang === "ar" ? "العربية" : "English";

        options.forEach(opt => {
          opt.classList.toggle("active", opt.dataset.lang === selectedLang);
        });

        dropdown.classList.remove("open");
      });
    });

    trigger.addEventListener("click", function () {
      dropdown.classList.toggle("open");
    });

    document.addEventListener("click", function (e) {
      if (!dropdown.contains(e.target)) {
        dropdown.classList.remove("open");
      }
    });
  }
  
});