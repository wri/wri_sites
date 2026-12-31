/**
 * @file
 * Configures AddToAny and replaces its copy link modal with an inline message.
 *
 * AddToAny's page.js reads window.a2a_config when it runs. It is deferred, so
 * this file must not be.
 */
(function () {
  const config = (window.a2a_config = window.a2a_config || {});
  config.callbacks = config.callbacks || [];

  // The module's "Additional JavaScript" setting is printed in the <head>. If
  // it already registers callbacks, leave its configuration in place.
  if (config.callbacks.length) return;

  config.overlays = config.overlays || [];
  config.templates = config.templates || {};
  config.icon_color = "transparent,#000000";
  config.num_services = 8;
  config.prioritize = [
    "copy_link",
    "linkedin",
    "facebook",
    "bluesky",
    "x",
    "email",
    "print",
  ];

  function showCopiedMessage(button, message) {
    if (!button) return;

    const existing =
      button.parentNode && button.parentNode.querySelector(".a2a-copy-toast");
    if (existing) existing.remove();

    const toast = document.createElement("span");
    toast.className = "a2a-copy-toast";
    toast.setAttribute("role", "status");
    toast.setAttribute("aria-live", "polite");
    toast.textContent = message;
    button.insertAdjacentElement("afterend", toast);

    window.setTimeout(() => {
      toast.classList.add("is-hiding");
      window.setTimeout(() => toast.remove(), 250);
    }, 1400);
  }

  // Copies text where the Clipboard API is missing or blocked.
  function fallbackCopy(text) {
    const textarea = document.createElement("textarea");
    textarea.value = text;
    textarea.setAttribute("readonly", "");
    textarea.style.position = "absolute";
    textarea.style.left = "-9999px";
    document.body.appendChild(textarea);
    textarea.select();
    try {
      return document.execCommand("copy");
    } catch (e) {
      return false;
    } finally {
      textarea.remove();
    }
  }

  config.callbacks.push({
    share(data) {
      if (!data || data.serviceCode !== "copy_link") return;

      const url = data.url || window.location.href;
      const copyWithFallback = () =>
        showCopiedMessage(
          data.node,
          fallbackCopy(url) ? "Link Copied" : "Copy failed",
        );

      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard
          .writeText(url)
          .then(() => showCopiedMessage(data.node, "Link Copied"))
          .catch(copyWithFallback);
      } else {
        copyWithFallback();
      }

      // Prevents AddToAny's own copy link modal.
      return { stop: true };
    },
  });
})();
