(() => {
  const adminAuthCard = document.getElementById("adminAuthCard");
  const adminLoginForm = document.getElementById("adminLoginForm");
  const adminPinInput = document.getElementById("adminPinInput");
  const adminAlert = document.getElementById("adminAlert");
  const adminAlertText = document.getElementById("adminAlertText");
  const adminDashboard = document.getElementById("adminDashboard");
  const durationInput = document.getElementById("durationInput");
  const autoApproveCheck = document.getElementById("autoApproveCheck");
  const saveSettingsBtn = document.getElementById("saveSettingsBtn");
  const togglePauseBtn = document.getElementById("togglePauseBtn");
  const prevSlideBtn = document.getElementById("prevSlideBtn");
  const nextSlideBtn = document.getElementById("nextSlideBtn");
  const refreshTvBtn = document.getElementById("refreshTvBtn");
  const refreshAdminBtn = document.getElementById("refreshAdminBtn");
  const adminPhotoGrid = document.getElementById("adminPhotoGrid");
  const adminPhotoCount = document.getElementById("adminPhotoCount");

  let adminPin = "";
  let isPaused = false;

  function showError(msg) {
    adminAlertText.textContent = msg;
    adminAlert.classList.remove("hidden");
  }

  function clearError() {
    adminAlert.classList.add("hidden");
  }

  function updatePauseLabel() {
    togglePauseBtn.textContent = isPaused ? "▶ Resume Slideshow" : "⏸ Pause Slideshow";
  }

  async function loadAdminData() {
    clearError();
    const res = await fetch("api/admin.php", {
      headers: { "X-Admin-Pin": adminPin },
    });
    if (res.status === 401) {
      showError("Invalid Admin PIN.");
      return false;
    }
    if (!res.ok) {
      showError("Failed to fetch admin photos.");
      return false;
    }
    const data = await res.json();
    adminAuthCard.classList.add("hidden");
    adminDashboard.classList.remove("hidden");

    durationInput.value = data.settings.slide_duration_seconds;
    autoApproveCheck.checked = Boolean(data.settings.auto_approve);
    isPaused = Boolean(data.settings.slideshow_paused);
    updatePauseLabel();

    renderAdminPhotos(data.photos || []);
    return true;
  }

  function renderAdminPhotos(photos) {
    adminPhotoCount.textContent = String(photos.length);
    adminPhotoGrid.innerHTML = "";

    for (const p of photos) {
      const card = document.createElement("div");
      card.className = "photo-card";

      const img = document.createElement("img");
      img.src = p.photo_url;
      img.alt = p.display_name;

      const body = document.createElement("div");
      body.className = "photo-card-body";

      const nameEl = document.createElement("strong");
      nameEl.textContent = `${p.display_name} (Visit #${p.visit_number})`;

      const meta = document.createElement("div");
      meta.className = "hint";
      meta.textContent = `${p.email_hint} • ${p.width}×${p.height} • Played ${p.play_count}×`;

      const badge = document.createElement("span");
      badge.className = `badge ${p.status}`;
      badge.textContent = p.status;

      const actions = document.createElement("div");
      actions.className = "row-actions";

      if (p.status !== "approved") {
        const approveBtn = document.createElement("button");
        approveBtn.className = "btn success sm";
        approveBtn.textContent = "Approve";
        approveBtn.addEventListener("click", () => setPhotoStatus(p.photo_id, "approved"));
        actions.appendChild(approveBtn);
      }

      if (p.status === "approved") {
        const hideBtn = document.createElement("button");
        hideBtn.className = "btn secondary sm";
        hideBtn.textContent = "Hide";
        hideBtn.addEventListener("click", () => setPhotoStatus(p.photo_id, "hidden"));
        actions.appendChild(hideBtn);
      }

      const delBtn = document.createElement("button");
      delBtn.className = "btn danger sm";
      delBtn.textContent = "Delete";
      delBtn.addEventListener("click", () => setPhotoStatus(p.photo_id, "deleted"));
      actions.appendChild(delBtn);

      body.append(nameEl, meta, badge, actions);
      card.append(img, body);
      adminPhotoGrid.appendChild(card);
    }
  }

  async function setPhotoStatus(photoId, status) {
    await fetch(`api/admin.php?action=photo&id=${encodeURIComponent(photoId)}`, {
      method: "PATCH",
      headers: {
        "Content-Type": "application/json",
        "X-Admin-Pin": adminPin,
      },
      body: JSON.stringify({ status }),
    });
    await loadAdminData();
  }

  async function updateSettings(payload) {
    const res = await fetch("api/admin.php?action=settings", {
      method: "PATCH",
      headers: {
        "Content-Type": "application/json",
        "X-Admin-Pin": adminPin,
      },
      body: JSON.stringify(payload),
    });
    if (res.ok) {
      const data = await res.json();
      isPaused = Boolean(data.settings.slideshow_paused);
      updatePauseLabel();
    }
  }

  async function sendControl(action) {
    const body = new FormData();
    body.append("action", action);
    await fetch("api/admin.php?action=control", {
      method: "POST",
      headers: { "X-Admin-Pin": adminPin },
      body,
    });
  }

  adminLoginForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    adminPin = adminPinInput.value.trim();
    await loadAdminData();
  });

  saveSettingsBtn.addEventListener("click", () =>
    updateSettings({
      slide_duration_seconds: Number(durationInput.value),
      auto_approve: autoApproveCheck.checked,
    })
  );

  togglePauseBtn.addEventListener("click", () =>
    updateSettings({ slideshow_paused: !isPaused })
  );
  prevSlideBtn.addEventListener("click", () => sendControl("prev"));
  nextSlideBtn.addEventListener("click", () => sendControl("next"));
  refreshTvBtn.addEventListener("click", () => sendControl("refresh"));
  refreshAdminBtn.addEventListener("click", loadAdminData);
})();
