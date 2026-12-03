(() => {
  const STORAGE_TOKEN = "vps_visitor_token";
  const STORAGE_CODE = "vps_visitor_code";
  const STORAGE_NAME = "vps_display_name";

  const form = document.getElementById("uploadForm");
  const displayNameInput = document.getElementById("displayName");
  const emailInput = document.getElementById("emailInput");
  const visitorCodeInput = document.getElementById("visitorCodeInput");
  const lookupBtn = document.getElementById("lookupBtn");
  const dropzone = document.getElementById("dropzone");
  const fileInput = document.getElementById("fileInput");
  const previewGrid = document.getElementById("previewGrid");
  const consentCheckbox = document.getElementById("consentCheckbox");
  const submitBtn = document.getElementById("submitBtn");
  const uploadProgress = document.getElementById("uploadProgress");
  const alertBox = document.getElementById("alertBox");
  const alertText = document.getElementById("alertText");
  const returningBanner = document.getElementById("returningBanner");
  const returningTitle = document.getElementById("returningTitle");
  const returningSub = document.getElementById("returningSub");
  const switchVisitorBtn = document.getElementById("switchVisitorBtn");
  const resultCard = document.getElementById("resultCard");
  const resultHeading = document.getElementById("resultHeading");
  const resultMessage = document.getElementById("resultMessage");
  const resultCode = document.getElementById("resultCode");
  const limitsHint = document.getElementById("limitsHint");
  const consentVersionLabel = document.getElementById("consentVersionLabel");
  const retentionDaysLabel = document.getElementById("retentionDaysLabel");

  let config = {
    max_file_size_mb: 5,
    max_files_per_upload: 5,
    allowed_mime_types: ["image/jpeg", "image/png", "image/webp"],
  };
  let selectedFiles = [];

  function showAlert(msg) {
    alertText.textContent = msg;
    alertBox.classList.remove("hidden");
  }

  function clearAlert() {
    alertBox.classList.add("hidden");
    alertText.textContent = "";
  }

  function showReturningVisitor(visitor) {
    returningTitle.textContent = `Welcome back, ${visitor.display_name}! (Visit #${visitor.visit_count})`;
    returningSub.textContent =
      `Matched profile ${visitor.email_hint} • Code ${visitor.visitor_code} • ` +
      `${visitor.previous_photo_count} previous photo(s) will also play on the display when you upload.`;
    returningBanner.classList.remove("hidden");

    if (!displayNameInput.value.trim()) {
      displayNameInput.value = visitor.display_name;
    }
    if (!visitorCodeInput.value.trim()) {
      visitorCodeInput.value = visitor.visitor_code;
    }
  }

  async function loadPublicConfig() {
    try {
      const res = await fetch("api/config.php");
      if (!res.ok) return;
      config = await res.json();
      limitsHint.textContent =
        `Allowed: JPEG, PNG, WebP • Max ${config.max_file_size_mb} MB each • Up to ${config.max_files_per_upload} photos`;
      consentVersionLabel.textContent = config.consent_version || "v1.0";
      retentionDaysLabel.textContent = String(config.photo_retention_days || 7);
    } catch {
      // Defaults remain active
    }
  }

  async function lookupVisitor(params) {
    try {
      const res = await fetch("api/lookup.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(params),
      });
      if (!res.ok) return null;
      const data = await res.json();
      if (data.found && data.visitor) {
        showReturningVisitor(data.visitor);
        return data.visitor;
      }
      return null;
    } catch {
      return null;
    }
  }

  function renderPreviews() {
    previewGrid.innerHTML = "";
    selectedFiles.forEach((file, idx) => {
      const card = document.createElement("div");
      card.className = "preview-item";

      const img = document.createElement("img");
      img.alt = file.name;
      const url = URL.createObjectURL(file);
      img.src = url;
      img.onload = () => URL.revokeObjectURL(url);

      const removeBtn = document.createElement("button");
      removeBtn.type = "button";
      removeBtn.className = "preview-remove";
      removeBtn.textContent = "×";
      removeBtn.title = "Remove photo";
      removeBtn.addEventListener("click", (e) => {
        e.stopPropagation();
        selectedFiles.splice(idx, 1);
        renderPreviews();
      });

      card.appendChild(img);
      card.appendChild(removeBtn);
      previewGrid.appendChild(card);
    });
  }

  function addFiles(fileList) {
    clearAlert();
    const maxBytes = config.max_file_size_mb * 1024 * 1024;
    const incoming = Array.from(fileList || []);

    for (const file of incoming) {
      if (selectedFiles.length >= config.max_files_per_upload) {
        showAlert(`You can upload at most ${config.max_files_per_upload} photos per submission.`);
        break;
      }
      if (!config.allowed_mime_types.includes(file.type)) {
        showAlert(`"${file.name}" is not a supported JPEG, PNG, or WebP image.`);
        continue;
      }
      if (file.size > maxBytes) {
        showAlert(`"${file.name}" exceeds the ${config.max_file_size_mb} MB size limit.`);
        continue;
      }
      selectedFiles.push(file);
    }
    renderPreviews();
  }

  dropzone.addEventListener("click", () => fileInput.click());
  dropzone.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      fileInput.click();
    }
  });
  fileInput.addEventListener("change", () => {
    addFiles(fileInput.files);
    fileInput.value = "";
  });
  dropzone.addEventListener("dragover", (e) => {
    e.preventDefault();
    dropzone.classList.add("dragover");
  });
  dropzone.addEventListener("dragleave", () => dropzone.classList.remove("dragover"));
  dropzone.addEventListener("drop", (e) => {
    e.preventDefault();
    dropzone.classList.remove("dragover");
    addFiles(e.dataTransfer.files);
  });

  lookupBtn.addEventListener("click", async () => {
    clearAlert();
    const email = emailInput.value.trim();
    const code = visitorCodeInput.value.trim();
    if (!email && !code) {
      showAlert("Enter your email or Visitor Code first to check previous visits.");
      return;
    }
    const found = await lookupVisitor({ email: email || null, visitor_code: code || null });
    if (!found) {
      returningBanner.classList.add("hidden");
      showAlert("No previous visit found for that email or code — you will be registered as a new visitor!");
    }
  });

  switchVisitorBtn.addEventListener("click", () => {
    localStorage.removeItem(STORAGE_TOKEN);
    localStorage.removeItem(STORAGE_CODE);
    localStorage.removeItem(STORAGE_NAME);
    returningBanner.classList.add("hidden");
    displayNameInput.value = "";
    emailInput.value = "";
    visitorCodeInput.value = "";
  });

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    clearAlert();

    const displayName = displayNameInput.value.trim();
    const email = emailInput.value.trim();
    if (displayName.length < 2) {
      showAlert("Please enter your name (at least 2 characters).");
      return;
    }
    if (!email || !email.includes("@")) {
      showAlert("Please enter a valid email address.");
      return;
    }
    if (selectedFiles.length === 0) {
      showAlert("Please select at least 1 photo to upload.");
      return;
    }
    if (!consentCheckbox.checked) {
      showAlert("Please check the Public Display & Privacy Consent box before uploading.");
      return;
    }

    const formData = new FormData();
    formData.append("display_name", displayName);
    formData.append("email", email);
    formData.append("consent_accepted", "true");

    const storedToken = localStorage.getItem(STORAGE_TOKEN);
    if (storedToken) {
      formData.append("visitor_token", storedToken);
    }
    if (visitorCodeInput.value.trim()) {
      formData.append("visitor_code", visitorCodeInput.value.trim());
    }
    // PHP requires "files[]" for multi-file $_FILES arrays
    selectedFiles.forEach((f) => formData.append("files[]", f));

    submitBtn.disabled = true;
    uploadProgress.textContent = "Uploading 0%...";

    const xhr = new XMLHttpRequest();
    xhr.open("POST", "api/upload.php");

    xhr.upload.addEventListener("progress", (evt) => {
      if (evt.lengthComputable) {
        const pct = Math.round((evt.loaded / evt.total) * 100);
        uploadProgress.textContent = pct < 100 ? `Uploading ${pct}%...` : "Validating & stripping EXIF...";
      }
    });

    xhr.onload = () => {
      submitBtn.disabled = false;
      uploadProgress.textContent = "";
      let data = {};
      try {
        data = JSON.parse(xhr.responseText);
      } catch {
        data = {};
      }

      if (xhr.status >= 200 && xhr.status < 300) {
        localStorage.setItem(STORAGE_TOKEN, data.visitor_token);
        localStorage.setItem(STORAGE_CODE, data.visitor_code);
        localStorage.setItem(STORAGE_NAME, data.display_name);

        selectedFiles = [];
        renderPreviews();

        resultHeading.textContent = data.is_returning
          ? `Welcome Back, ${data.display_name}!`
          : `Thanks, ${data.display_name}!`;
        resultMessage.textContent = data.message;
        resultCode.textContent = data.visitor_code;
        resultCard.classList.remove("hidden");
        resultCard.scrollIntoView({ behavior: "smooth" });

        showReturningVisitor({
          display_name: data.display_name,
          email_hint: data.email_hint,
          visitor_code: data.visitor_code,
          visit_count: data.visit_number,
          previous_photo_count:
            (data.uploaded_photos?.length || 0) + (data.previous_photos_queued?.length || 0),
        });
      } else {
        showAlert(data.detail || "Upload failed. Please check your files and try again.");
      }
    };

    xhr.onerror = () => {
      submitBtn.disabled = false;
      uploadProgress.textContent = "";
      showAlert("Network error during upload. Please try again.");
    };

    xhr.send(formData);
  });

  (async () => {
    await loadPublicConfig();
    const token = localStorage.getItem(STORAGE_TOKEN);
    if (token) {
      await lookupVisitor({ visitor_token: token });
    }
  })();
})();
