
(function () {
  const toggle = document.querySelector("[data-menu]");
  const nav = document.querySelector("[data-nav]");

  if (!toggle || !nav) return;

  toggle.setAttribute("aria-expanded", "false");

  toggle.addEventListener("click", function () {
    const isOpen = nav.classList.toggle("open");

    toggle.setAttribute("aria-expanded", String(isOpen));
  });

  nav.querySelectorAll("a").forEach(function (link) {
    link.addEventListener("click", function () {
      nav.classList.remove("open");
      toggle.setAttribute("aria-expanded", "false");
    });
  });

  window.addEventListener("resize", function () {
    if (window.innerWidth > 768) {
      nav.classList.remove("open");
      toggle.setAttribute("aria-expanded", "false");
    }
  });
})();


function overlap(a, b) {
  if (!a.length || !b.length) return 0;
  const setB = new Set(b);
  const hits = a.filter((x) => setB.has(x)).length;
  return hits / Math.max(a.length, 1);
}

function scoreMajor(major, profile) {
  const gpa = Number(profile.gpa);
  let gpaFit = 0;
  if (gpa >= major.minGpa) {
    gpaFit = 1;
  } else if (gpa >= major.minGpa - 8) {
    gpaFit = 0.45;
  } else if (gpa >= major.minGpa - 15) {
    gpaFit = 0.15;
  }

  const streamFit = major.streams.includes(profile.stream) ? 1 : 0.2;
  const interestFit = overlap(major.interests, profile.interests);
  const skillFit = overlap(major.skills, profile.skills);

  let financeFit = 0.7;
  if (profile.finance === "low") {
    financeFit = major.cost === "low" ? 1 : major.cost === "medium" ? 0.55 : 0.15;
  } else if (profile.finance === "medium") {
    financeFit = major.cost === "high" ? 0.55 : 1;
  } else {
    financeFit = 1;
  }

  const unis = major.universities.map(getUniversity).filter(Boolean);
  const nearby = unis.some((u) => u.city === profile.city);
  let locationFit = nearby ? 1 : profile.canMove ? 0.7 : 0.25;

  const total =
    gpaFit * 0.35 +
    interestFit * 0.25 +
    skillFit * 0.2 +
    financeFit * 0.1 +
    locationFit * 0.1;

  return {
    score: Math.round(total * streamFit * 100),
    gpaFit,
    streamFit,
    nearby,
    reasons: buildReasons(major, profile, { gpaFit, streamFit, interestFit, skillFit, financeFit, nearby }),
  };
}

function buildReasons(major, profile, parts) {
  const reasons = [];
  if (parts.gpaFit === 1) reasons.push("معدلك ضمن النطاق التقريبي المطلوب");
  else if (parts.gpaFit > 0) reasons.push("معدلك قريب من الحد الأدنى، وقد تحتاج خطة بديلة أو انتظار سنة");
  else reasons.push("المعدل الحالي أقل من الحد التقريبي لهذا التخصص");

  if (parts.streamFit === 1) reasons.push("يتوافق مع فرع توجيهيك");
  else reasons.push("قد لا يتاح مباشرة لفرعك في كل الجامعات");

  if (parts.interestFit > 0) reasons.push("يقترب من اهتماماتك المحددة");
  if (parts.skillFit > 0) reasons.push("يستفيد من مهاراتك");
  if (parts.nearby) reasons.push("يُدرَّس في جامعات بمدينتك أو قربها");
  else if (profile.canMove) reasons.push("يتطلب الانتقال لمدينة أخرى، وأنت مستعد لذلك");
  else reasons.push("قد يبعد عن مكان سكنك");
  return reasons;
}

function matchMajors(profile) {
  return MAJORS.map((major) => {
    const result = scoreMajor(major, profile);
    return { major, ...result };
  })
    .sort((a, b) => b.score - a.score)
    .slice(0, 6);
}

function openModal(html) {
  closeModal();
  const wrap = document.createElement("div");
  wrap.className = "modal";
  wrap.innerHTML = '<div class="modal-card">' + html + "</div>";
  wrap.addEventListener("click", function (e) {
    if (e.target === wrap) closeModal();
  });
  document.body.appendChild(wrap);
}

function closeModal() {
  const m = document.querySelector(".modal");
  if (m) m.remove();
}
