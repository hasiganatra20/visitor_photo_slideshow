(() => {
  const STORAGE_TOKEN = "vps_visitor_token";

  const lookupForm = document.getElementById("portalLookupForm");
  const portalEmail = document.getElementById("portalEmail");
  const portalCode = document.getElementById("portalCode");
  const portalAlert = document.getElementById("portalAlert");
  const portalAlertText = document.getElementById("portalAlertText");
  const portalContent = document.getElementById("portalContent");
  const portalVisitorHeader = document.getElementById("portalVisitorHeader");
  const portalVisitorSub = document.getElementById("portalVisitorSub");
  const myPhotoGrid = document.getElementById("myPhotoGrid");
  const noPhotosMsg = document.getElementById("noPhotosMsg");
  const revokeAllBtn = document.getElementById("revokeAllBtn");

  let activeToken = localStorage.getItem(STORAGE_TOKEN) || "";

  function showError(msg) {
    portalAlertText.textContent = msg;
    portalAlert.classList.remove("hidden");
  }

  function clearError() {
    portalAlert.classList.add("hidden");
  }

  function renderPortal(data) {
    activeToken = data.visitor_token;
    localStorage.setItem(STORAGE_TOKEN, activeToken);

    portalVisitorHeader.textContent = `${data.display_name} (${data.visitor_code})`;
    portalVisitorSub.textContent = `${data.email_hint} • ${data.visit_count} visit(s) • ${data.photos.length} photo(s)`;
    portalContent.classList.remove("hidden");
    myPhotoGrid.innerHTML = "";

    if (!data.photos.length) {
      noPhotosMsg.classList.remove("hidden");
      return;
    }
    noPhotosMsg.classList.add("hidden");

    for (const photo of data.photos) {
      const card = document.createElement("div");
      card.className = "photo-card";

      const img = document.createElement("img");
      img.src = photo.photo_url;
      img.alt = photo.original_filename;

      const body = document.createElement("div");
      body.className = "photo-card-body";

      const title = document.createElement("strong");
      title.textContent = photo.original_filename;

      const badge = document.createElement("span");
      badge.className = `badge ${photo.status}`;
      badge.textContent = photo.status;

      const meta = document.createElement("div");
      meta.className = "hint";
      meta.textContent = `Visit #${photo.visit_number} • Played ${photo.play_count}×`;

      const delBtn = document.createElement("button");
      delBtn.type = "button";
      delBtn.className = "btn danger sm";
      delBtn.textContent = "Delete Photo";
      delBtn.addEventListener("click", () => deleteSinglePhoto(photo.photo_id));

      body.append(title, badge, meta, delBtn);
      card.append(img, body);
      myPhotoGrid.appendChild(card);
    }
  }

  async function loadPortal(payload) {
    clearError();
    try {
      const res = await fetch("api/my_photos.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!res.ok) {
        showError(data.detail || "Could not load visitor photos.");
        return;
      }
      renderPortal(data);
    } catch {
      showError("Network error while loading your photos.");
    }
  }

  async function deleteSinglePhoto(photoId) {
    if (!activeToken) return;
    clearError();
    const res = await fetch(`api/my_photos.php?id=${encodeURIComponent(photoId)}`, {
      method: "DELETE",
      headers: { "X-Visitor-Token": activeToken },
    });
    if (!res.ok) {
      const err = await res.json().catch(() => ({}));
      showError(err.detail || "Failed to delete photo.");
      return;
    }
    await loadPortal({ visitor_token: activeToken });
  }

  revokeAllBtn.addEventListener("click", async () => {
    if (!activeToken) return;
    if (!confirm("Withdraw display consent and permanently delete ALL your photos?")) {
      return;
    }
    clearError();
    const res = await fetch("api/revoke_consent.php", {
      method: "POST",
      headers: { "X-Visitor-Token": activeToken },
    });
    if (!res.ok) {
      const err = await res.json().catch(() => ({}));
      showError(err.detail || "Failed to revoke consent.");
      return;
    }
    localStorage.removeItem(STORAGE_TOKEN);
    await loadPortal({ visitor_token: activeToken });
  });

  lookupForm.addEventListener("submit", (e) => {
    e.preventDefault();
    loadPortal({
      email: portalEmail.value.trim(),
      visitor_code: portalCode.value.trim(),
    });
  });

  if (activeToken) {
    loadPortal({ visitor_token: activeToken });
  }
})();
