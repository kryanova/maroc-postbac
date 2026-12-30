(() => {
  "use strict";

  // All date calculations use Morocco's UTC+01:00 offset for this launch date.
  // Progress begins at 24/12/2026 00:00 and reaches 100% at 02/01/2027 00:00.
  const START_DATE = new Date("2026-12-24T00:00:00+01:00").getTime();
  const TARGET_DATE = new Date("2027-01-02T00:00:00+01:00").getTime();

  const elements = {
    days: document.getElementById("days"),
    hours: document.getElementById("hours"),
    minutes: document.getElementById("minutes"),
    seconds: document.getElementById("seconds"),
    progressLabel: document.getElementById("progress-label"),
    progressFill: document.getElementById("progress-fill"),
    progressTrack: document.getElementById("progress-track"),
    countdown: document.getElementById("countdown")
  };

  const pad = value => String(value).padStart(2, "0");

  function update() {
    const now = Date.now();
    const remaining = Math.max(0, TARGET_DATE - now);

    const days = Math.floor(remaining / 86400000);
    const hours = Math.floor((remaining % 86400000) / 3600000);
    const minutes = Math.floor((remaining % 3600000) / 60000);
    const seconds = Math.floor((remaining % 60000) / 1000);

    elements.days.textContent = pad(days);
    elements.hours.textContent = pad(hours);
    elements.minutes.textContent = pad(minutes);
    elements.seconds.textContent = pad(seconds);

    const duration = TARGET_DATE - START_DATE;
    const elapsed = now - START_DATE;
    const progress = Math.min(100, Math.max(0, (elapsed / duration) * 100));
    const formattedProgress = progress.toFixed(2);

    elements.progressLabel.textContent = `${formattedProgress}%`;
    elements.progressFill.style.width = `${progress}%`;
    elements.progressTrack.setAttribute("aria-valuenow", formattedProgress);

    if (remaining <= 0) {
      window.location.replace("../index.php");
    }
  }

  document.getElementById("year").textContent = new Date().getFullYear();
  update();
  window.setInterval(update, 1000);
})();