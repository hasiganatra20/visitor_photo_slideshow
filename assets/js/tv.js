(() => {
  const tvAmbientBg = document.getElementById("tvAmbientBg");
  const tvPhoto = document.getElementById("tvPhoto");
  const tvEmpty = document.getElementById("tvEmpty");
  const tvOverlayBottom = document.getElementById("tvOverlayBottom");
  const tvVisitorName = document.getElementById("tvVisitorName");
  const tvBadge = document.getElementById("tvBadge");
  const tvVisitText = document.getElementById("tvVisitText");
  const tvProgressBar = document.getElementById("tvProgressBar");
  const tvDot = document.getElementById("tvDot");
  const tvStatusText = document.getElementById("tvStatusText");
  const tvJoinUrl = document.getElementById("tvJoinUrl");
  const tvCornerUrl = document.getElementById("tvCornerUrl");

  const uploadUrl = new URL("index.php", window.location.href).href;
  tvJoinUrl.textContent = uploadUrl;
  tvCornerUrl.textContent = uploadUrl;

  let ambientSlides = [];
  let priorityQueue = [];
  let ambientIndex = 0;
  let currentSlide = null;
  let slideDurationSeconds = 8;
  let slideshowPaused = false;
  let slideTimer = null;
  let progressAnim = null;
  let slideStartedAt = 0;
  let lastEventId = 0;

  function updateStatusIndicator() {
    if (slideshowPaused) {
      tvDot.classList.add("paused");
      tvStatusText.textContent = "Paused by Host";
    } else {
      tvDot.classList.remove("paused");
      tvStatusText.textContent = document.fullscreenElement ? "Live" : "Live • Press F for Fullscreen";
    }
  }

  function clearTimers() {
    if (slideTimer) {
      clearTimeout(slideTimer);
      slideTimer = null;
    }
    if (progressAnim) {
      cancelAnimationFrame(progressAnim);
      progressAnim = null;
    }
  }

  function showEmptyState() {
    currentSlide = null;
    clearTimers();
    tvPhoto.classList.add("hidden");
    tvPhoto.classList.remove("visible");
    tvOverlayBottom.classList.add("hidden");
    tvAmbientBg.style.backgroundImage = "none";
    tvEmpty.classList.remove("hidden");
    tvProgressBar.style.width = "0%";
  }

  function animateProgress() {
    if (slideshowPaused || !currentSlide) return;
    const elapsed = (performance.now() - slideStartedAt) / 1000;
    const pct = Math.min(100, (elapsed / slideDurationSeconds) * 100);
    tvProgressBar.style.width = `${pct}%`;
    if (pct < 100) {
      progressAnim = requestAnimationFrame(animateProgress);
    }
  }

  function scheduleNextSlide() {
    clearTimers();
    if (slideshowPaused || !currentSlide) return;
    slideStartedAt = performance.now();
    tvProgressBar.style.width = "0%";
    progressAnim = requestAnimationFrame(animateProgress);
    slideTimer = setTimeout(() => {
      advanceSlide();
    }, slideDurationSeconds * 1000);
  }

  function renderSlide(slide) {
    currentSlide = slide;
    tvEmpty.classList.add("hidden");
    tvPhoto.classList.remove("hidden", "visible");
    tvOverlayBottom.classList.remove("hidden");

    const preloader = new Image();
    preloader.onload = () => {
      tvPhoto.src = slide.photo_url;
      tvAmbientBg.style.backgroundImage = `url("${slide.photo_url}")`;
      requestAnimationFrame(() => {
        tvPhoto.classList.add("visible");
      });
    };
    preloader.onerror = () => advanceSlide();
    preloader.src = slide.photo_url;

    tvVisitorName.textContent = slide.display_name;

    if (slide.is_new) {
      tvBadge.textContent = "Just Uploaded";
      tvBadge.className = "tv-tag new";
    } else if (slide.is_memory) {
      tvBadge.textContent = "Returning Memory";
      tvBadge.className = "tv-tag memory";
    } else {
      tvBadge.textContent = "Visitor Gallery";
      tvBadge.className = "tv-tag memory";
    }

    tvVisitText.textContent = slide.is_returning_visitor
      ? `Returning Visitor • Visit #${slide.visit_number}`
      : `Visit #${slide.visit_number}`;

    fetch(`api/played.php?id=${encodeURIComponent(slide.photo_id)}`, { method: "POST" }).catch(() => {});
    scheduleNextSlide();
  }

  function pickNextSlide() {
    if (priorityQueue.length > 0) {
      return priorityQueue.shift();
    }
    if (ambientSlides.length === 0) {
      return null;
    }
    if (ambientIndex >= ambientSlides.length) {
      ambientIndex = 0;
    }
    const chosen = ambientSlides[ambientIndex];
    ambientIndex = (ambientIndex + 1) % ambientSlides.length;
    return chosen;
  }

  function advanceSlide() {
    if (slideshowPaused) return;
    const next = pickNextSlide();
    if (!next) {
      showEmptyState();
      return;
    }
    renderSlide(next);
  }

  function stepBackward() {
    if (ambientSlides.length === 0) return;
    ambientIndex = (ambientIndex - 2 + ambientSlides.length) % ambientSlides.length;
    advanceSlide();
  }

  function upsertAmbientSlides(newSlides) {
    const existingIds = new Set(ambientSlides.map((s) => s.photo_id));
    for (const slide of newSlides) {
      if (!existingIds.has(slide.photo_id)) {
        ambientSlides.unshift({ ...slide, is_new: false });
        existingIds.add(slide.photo_id);
      }
    }
  }

  function removePhotosById(photoIds) {
    const toRemove = new Set(photoIds);
    priorityQueue = priorityQueue.filter((s) => !toRemove.has(s.photo_id));
    ambientSlides = ambientSlides.filter((s) => !toRemove.has(s.photo_id));
    if (ambientIndex >= ambientSlides.length) {
      ambientIndex = 0;
    }
    if (currentSlide && toRemove.has(currentSlide.photo_id)) {
      advanceSlide();
    }
  }

  function handleEvent(evt) {
    const payload = evt.payload || {};
    if (evt.type === "enqueue") {
      const incoming = payload.slides || [];
      if (incoming.length === 0) return;
      upsertAmbientSlides(incoming);
      priorityQueue.push(...incoming);
      if (!slideshowPaused && (!currentSlide || (!currentSlide.is_new && payload.interrupt_ambient))) {
        advanceSlide();
      }
    } else if (evt.type === "remove") {
      removePhotosById(payload.photo_ids || []);
    } else if (evt.type === "settings") {
      if (typeof payload.slide_duration_seconds === "number") {
        slideDurationSeconds = payload.slide_duration_seconds;
      }
      if (typeof payload.slideshow_paused === "boolean") {
        slideshowPaused = payload.slideshow_paused;
      }
      updateStatusIndicator();
      if (slideshowPaused) clearTimers();
      else if (currentSlide) scheduleNextSlide();
      else advanceSlide();
    } else if (evt.type === "control") {
      if (payload.action === "next") {
        slideshowPaused = false;
        updateStatusIndicator();
        advanceSlide();
      } else if (payload.action === "prev") {
        slideshowPaused = false;
        updateStatusIndicator();
        stepBackward();
      } else if (payload.action === "refresh") {
        loadPlaylist(true);
      }
    }
  }

  async function loadPlaylist(resetDisplay = false) {
    try {
      const res = await fetch("api/playlist.php");
      if (!res.ok) return;
      const data = await res.json();
      slideDurationSeconds = data.slide_duration_seconds || 8;
      slideshowPaused = Boolean(data.slideshow_paused);
      ambientSlides = data.slides || [];
      if (typeof data.latest_event_id === "number" && data.latest_event_id > lastEventId) {
        lastEventId = data.latest_event_id;
      }
      updateStatusIndicator();

      if (ambientSlides.length === 0 && priorityQueue.length === 0) {
        showEmptyState();
      } else if (!currentSlide || resetDisplay) {
        ambientIndex = 0;
        advanceSlide();
      }
    } catch {
      // Retry next interval
    }
  }

  async function pollEvents() {
    try {
      const res = await fetch(`api/events.php?since=${encodeURIComponent(lastEventId)}`);
      if (!res.ok) return;
      const data = await res.json();
      if (typeof data.latest_event_id === "number") {
        lastEventId = data.latest_event_id;
      }
      for (const evt of data.events || []) {
        handleEvent(evt);
      }
    } catch {
      // Non-fatal
    }
  }

  document.addEventListener("keydown", (e) => {
    if (e.key === "f" || e.key === "F") {
      if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.().catch(() => {});
      } else {
        document.exitFullscreen?.().catch(() => {});
      }
    } else if (e.key === "ArrowRight") {
      advanceSlide();
    } else if (e.key === "ArrowLeft") {
      stepBackward();
    } else if (e.key === " ") {
      e.preventDefault();
      slideshowPaused = !slideshowPaused;
      updateStatusIndicator();
      if (slideshowPaused) clearTimers();
      else scheduleNextSlide();
    }
  });

  document.addEventListener("fullscreenchange", updateStatusIndicator);

  loadPlaylist(true);
  setInterval(pollEvents, 1500);
  setInterval(() => loadPlaylist(false), 45000);
})();
