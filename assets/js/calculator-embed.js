(() => {
  window.addEventListener("message", (event) => {
    const frame = document.querySelector("#scientific-calculator-frame");
    if (
      !frame ||
      event.origin !== window.location.origin ||
      event.source !== frame.contentWindow ||
      !event.data ||
      event.data.type !== "mpb-calculator:resize" ||
      !Number.isFinite(event.data.height)
    ) {
      return;
    }

    const height = Math.min(6000, Math.max(700, Math.ceil(event.data.height)));
    frame.style.height = `${height}px`;
  });
})();
