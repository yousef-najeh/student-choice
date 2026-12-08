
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

/*
  وزن كل جزء من درجة التوافق. الميول (اختبار الميول والهوايات) والمهارات معًا 45%،
  بنسبة 60% للميول و40% للمهارات. إذا لم يُجب الطالب عن اختبار الميول يُحذف جزؤه
  وتُوزَّع الأوزان الباقية على 100% (المعدل 48%، المهارات 25%، المالي 14%، الموقع 14%).
*/
const SCORE_WEIGHTS = { gpa: 0.35, desires: 0.27, skills: 0.18, finance: 0.1, location: 0.1 };

/*
  مدى توافق تخصص مع ميول الطالب، من 0 إلى 1: متوسط نِسَب الطالب في أنواع الميول
  الموسوم بها التخصص، منسوبًا إلى أقوى ميل عنده (فأقوى ميوله = 1).
  desires = {نوع الميل: نسبة 0-100} من اختبار الميول والهوايات.
  تعيد null إذا لم يُجب الطالب عن الاختبار (أو كانت كل نسبه صفرًا)، فيُحذف هذا الجزء من الدرجة.
*/
function desireFit(major, desires) {
  if (!desires) return null;

  const top = Math.max(0, ...Object.values(desires).map(Number));
  if (!top) return null;

  const types = major.desires || [];
  if (!types.length) return 0;

  const sum = types.reduce((total, type) => total + (Number(desires[type]) || 0), 0);
  return sum / types.length / top;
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
  const desiresFit = desireFit(major, profile.desires);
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

  const parts = [
    [gpaFit, SCORE_WEIGHTS.gpa],
    [skillFit, SCORE_WEIGHTS.skills],
    [financeFit, SCORE_WEIGHTS.finance],
    [locationFit, SCORE_WEIGHTS.location],
  ];
  if (desiresFit !== null) parts.push([desiresFit, SCORE_WEIGHTS.desires]);

  const weight = parts.reduce((sum, part) => sum + part[1], 0);
  const total = parts.reduce((sum, part) => sum + part[0] * part[1], 0) / weight;

  return {
    score: Math.round(total * streamFit * 100),
    gpaFit,
    streamFit,
    desiresFit,
    nearby,
    reasons: buildReasons(major, profile, { gpaFit, streamFit, desiresFit, skillFit, financeFit, nearby }),
  };
}

function buildReasons(major, profile, parts) {
  const reasons = [];
  if (parts.gpaFit === 1) reasons.push("معدلك ضمن النطاق التقريبي المطلوب");
  else if (parts.gpaFit > 0) reasons.push("معدلك قريب من الحد الأدنى، وقد تحتاج خطة بديلة أو انتظار سنة");
  else reasons.push("المعدل الحالي أقل من الحد التقريبي لهذا التخصص");

  if (parts.streamFit === 1) reasons.push("يتوافق مع فرع توجيهيك");
  else reasons.push("قد لا يتاح مباشرة لفرعك في كل الجامعات");

  if (parts.desiresFit !== null && parts.desiresFit >= 0.75) reasons.push("يتوافق بقوة مع ميولك وهواياتك");
  else if (parts.desiresFit !== null && parts.desiresFit >= 0.4) reasons.push("يقترب من ميولك وهواياتك");
  if (parts.skillFit > 0) reasons.push("يستفيد من مهاراتك");
  if (parts.nearby) reasons.push("يُدرَّس في جامعات بمدينتك أو قربها");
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

/*
  نتائج الاختبارين الاختياريين (الميول والهوايات، والمهارات).
  نتيجة الميول {نوع: نسبة} تبقى في sessionStorage طوال الجلسة، وتُحفظ في حساب الطالب
  المسجَّل (PUT /api/user/test-results) ليُعاد استخدامها لاحقًا.
*/
const DESIRE_RESULTS_KEY = "nextStepDesireResults";

function getDesireResults() {
  try {
    const value = JSON.parse(sessionStorage.getItem(DESIRE_RESULTS_KEY));
    return value && typeof value === "object" && !Array.isArray(value) ? value : null;
  } catch (error) {
    return null;
  }
}

function setDesireResults(percents) {
  if (percents) sessionStorage.setItem(DESIRE_RESULTS_KEY, JSON.stringify(percents));
  else sessionStorage.removeItem(DESIRE_RESULTS_KEY);
}

/*
  نتيجة اختبار المهارات كاملة: {top: [رموز أعلى ثلاث مهارات], percents: {رمز المهارة: نسبة}}.
  تبقى في الجلسة لتُحفظ في الحساب حتى لو سجّل الطالب دخوله بعد الاختبار.
  (nextStepSkillResults مفتاح آخر: رموز A-H التي ينقلها الاختبار إلى الخطوة 4 ثم تُمسح.)
*/
const SKILL_RESULTS_KEY = "nextStepSkillTestResult";

function getSkillResults() {
  try {
    const value = JSON.parse(sessionStorage.getItem(SKILL_RESULTS_KEY));
    return value && Array.isArray(value.top) ? value : null;
  } catch (error) {
    return null;
  }
}

function setSkillResults(result) {
  if (result) sessionStorage.setItem(SKILL_RESULTS_KEY, JSON.stringify(result));
  else sessionStorage.removeItem(SKILL_RESULTS_KEY);
}

// يحفظ نتيجة اختبار في حساب الطالب إن كان مسجَّلًا؛ الزائر والمشرف لا يُحفظ لهما شيء.
function saveTestResultsToAccount(payload) {
  const user = typeof Api !== "undefined" && Api.getToken() ? Api.getUser() : null;
  if (!user || user.role !== "student") return Promise.resolve(false);

  return Api.put("/user/test-results", payload)
    .then(function () {
      return true;
    })
    .catch(function (error) {
      console.error("تعذّر حفظ نتيجة الاختبار في الحساب:", error);
      return false;
    });
}

/*
  يوفّق نتيجتي الاختبارين (الميول، والمهارات) بين الجلسة وحساب الطالب المسجَّل، ويعيد بيانات المستخدم (أو null للزائر):
    - نتيجة في الجلسة تختلف عن الحساب (أُجري الاختبار قبل تسجيل الدخول) ← تُحفظ في الحساب.
    - لا نتيجة في الجلسة ← تُحمَّل نتيجة الحساب إلى الجلسة ليستخدمها اختبار التوجيه.
*/
function syncTestResultsWithAccount() {
  if (typeof Api === "undefined" || !Api.getToken()) return Promise.resolve(null);

  return Api.get("/user").then(function (response) {
    const user = response.data;
    if (!user.profile) return user;

    const profile = user.profile;
    const payload = {};

    const desires = getDesireResults();
    if (desires && JSON.stringify(desires) !== JSON.stringify(profile.desires_result)) {
      payload.desires = desires;
      profile.desires_result = desires;
    } else if (!desires && profile.desires_result) {
      setDesireResults(profile.desires_result);
    }

    const skills = getSkillResults();
    const savedSkills = { top: profile.skills_result || [], percents: profile.skills_percents || null };
    // Compared skill by skill: the session and the account list the percentages in different orders.
    const sameSkills = skills &&
      skills.top.join() === savedSkills.top.join() &&
      SKILLS.every(function (s) {
        return ((skills.percents || {})[s.id] ?? null) === ((savedSkills.percents || {})[s.id] ?? null);
      });
    if (skills && !sameSkills) {
      payload.skills = skills;
      profile.skills_result = skills.top;
      profile.skills_percents = skills.percents;
    } else if (!skills && savedSkills.top.length) {
      setSkillResults(savedSkills);
    }

    if (!Object.keys(payload).length) return user;

    return saveTestResultsToAccount(payload).then(function () {
      return user;
    });
  });
}

function getDesireLabel(id) {
  const d = DESIRES.find((x) => x.id === id);
  return d ? d.label : id;
}

// أنواع الميول مرتبة من الأقوى: [{id, label, percent}].
function rankDesires(percents) {
  return DESIRES.map(function (d, index) {
    return { id: d.id, label: d.label, percent: Number(percents[d.id]) || 0, index: index };
  }).sort(function (a, b) {
    return b.percent - a.percent || a.index - b.index;
  });
}

// يرسم شريطًا لكل نوع ميل داخل container، مع إبراز الأعلى (limit اختياري لعرض الأوائل فقط).
function renderDesireBars(container, percents, limit) {
  renderPercentBars(container, rankDesires(percents).slice(0, limit || DESIRES.length));
}

// يرسم شريطًا لكل مهارة من نتيجة اختبار المهارات {top, percents}، وأعلى ثلاث مهارات أولًا.
function renderSkillBars(container, result) {
  const percents = result.percents || {};
  const items = SKILLS.map(function (s, index) {
    const rank = result.top.indexOf(s.id);
    return { label: s.label, percent: Number(percents[s.id]) || 0, rank: rank === -1 ? 99 : rank, index: index };
  }).sort(function (a, b) {
    return a.rank - b.rank || b.percent - a.percent || a.index - b.index;
  });

  renderPercentBars(container, items);
}

// items = [{label, percent}] مرتبة؛ تُبرَز الثلاثة الأولى إن كانت نسبتها أكبر من صفر.
function renderPercentBars(container, items) {
  container.replaceChildren();

  const list = document.createElement("div");
  list.className = "desire-bars";

  items.forEach(function (item, index) {
      const row = document.createElement("div");
      row.className = "desire-row" + (index < 3 && item.percent > 0 ? " desire-row-top" : "");

      const head = document.createElement("div");
      head.className = "desire-row-head";

      const name = document.createElement("span");
      name.textContent = item.label;

      const value = document.createElement("strong");
      value.textContent = item.percent + "%";

      head.append(name, value);

      const track = document.createElement("div");
      track.className = "desire-track";
      track.setAttribute("role", "progressbar");
      track.setAttribute("aria-label", item.label);
      track.setAttribute("aria-valuemin", "0");
      track.setAttribute("aria-valuemax", "100");
      track.setAttribute("aria-valuenow", String(item.percent));

      const fill = document.createElement("div");
      fill.className = "desire-fill";
      fill.style.width = item.percent + "%";

      track.appendChild(fill);
      row.append(head, track);
      list.appendChild(row);
    });

  container.appendChild(list);
}
