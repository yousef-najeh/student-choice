
const results = document.getElementById("results");

(function () {
  "use strict";

  const form = document.getElementById("assessForm");
  if (!form) return;

  const city = document.getElementById("city");
  const village = document.getElementById("village");
  const stream = document.getElementById("stream");
  const gpa = document.getElementById("gpa");
  const gpaValue = document.getElementById("gpaValue");
  const desiresInvite = document.getElementById("desiresInvite");
  const desiresDone = document.getElementById("desiresDone");
  const desiresSummary = document.getElementById("desiresSummary");
  const skillBox = document.getElementById("skillChoices");
  const steps = Array.from(document.querySelectorAll(".step"));
  const nextBtn = document.getElementById("nextBtn");
  const prevBtn = document.getElementById("prevBtn");
  const bar = document.getElementById("progressBar");
  const stepLabel = document.getElementById("stepLabel");
  const skillsTestLink = document.getElementById("skillsTestLink");
  const skillsFilledNote = document.getElementById("skillsFilledNote");

  
let current = 0;

// التمييز بين بدء اختبار جديد والعودة من اختبار المهارات
const params = new URLSearchParams(window.location.search);
const returnedFromSkills = params.get("from") === "skills-test";
// العودة من اختبار الميول والهوايات (الخطوة 3)
const returnedFromDesires = params.get("from") === "desires-test";

// مسح البيانات القديمة عند فتح اختبار التوجيه بشكل عادي
if (!returnedFromSkills && !returnedFromDesires) {
  sessionStorage.removeItem("nextStepAssessment");
  sessionStorage.removeItem("nextStepSkillResults");
}


  CITIES.forEach(function (c) {
    const opt = document.createElement("option");
    opt.value = c;
    opt.textContent = c;
    city.appendChild(opt);
  });

  // قرى المدينة المختارة؛ الخيار الأول (قيمة فارغة) = السكن في المدينة نفسها.
  function fillVillages(selectedVillage) {
    village.replaceChildren();

    const inCity = document.createElement("option");
    inCity.value = "";
    inCity.textContent = "أسكن في المدينة نفسها";
    village.appendChild(inCity);

    getVillages(city.value).forEach(function (v) {
      const opt = document.createElement("option");
      opt.value = v.name;
      opt.textContent = v.name;
      village.appendChild(opt);
    });

    village.value = selectedVillage || "";
    if (village.selectedIndex === -1) village.value = "";
  }

  fillVillages("");

  city.addEventListener("change", function () {
    fillVillages("");
    saveAssessmentState();
  });

  village.addEventListener("change", saveAssessmentState);

  STREAMS.forEach(function (s) {
    const opt = document.createElement("option");
    opt.value = s.id;
    opt.textContent = s.label;
    stream.appendChild(opt);
  });

  function renderChoices(container, items, key) {
    if (!container) return;

    container.replaceChildren();

    items.forEach(function (item) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "choice";
      btn.dataset[key] = item.id;
      btn.textContent = item.label;

      btn.addEventListener("click", function () {
        btn.classList.toggle("selected");
        saveAssessmentState();
      });

      container.appendChild(btn);
    });
  }

  // الخطوة 3: دعوة إلى اختبار الميول والهوايات، أو ملخص نتيجته إن كان الطالب أجراه
  // (في هذه الجلسة، أو سابقًا وحُفظت في حسابه).
  function updateDesiresStep() {
    const desires = getDesireResults();

    desiresInvite.classList.toggle("hidden", Boolean(desires));
    desiresDone.classList.toggle("hidden", !desires);
    if (desires) renderDesireBars(desiresSummary, desires, 3);
  }

  updateDesiresStep();

  // الاختباران الاختياريان للمسجَّلين فقط؛ نوضّح ذلك للزائر قبل أن يضغط.
  if (!Api.getToken()) {
    document.querySelectorAll("[data-login-note]").forEach(function (note) {
      note.classList.remove("hidden");
    });
  }

  document.querySelectorAll("#desiresTestLink, #desiresRetakeLink").forEach(function (link) {
    link.addEventListener("click", function () {
      saveAssessmentState();
    });
  });
  renderChoices(skillBox, SKILLS, "skill");

  document.querySelectorAll("[data-finance]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      document.querySelectorAll("[data-finance]").forEach(function (b) {
        b.classList.remove("selected");
      });

      btn.classList.add("selected");
      saveAssessmentState();
    });
  });

  gpa.addEventListener("input", function () {
    gpaValue.textContent = Number(gpa.value).toFixed(1);
    saveAssessmentState();
  });

  function selected(container, attr) {
    if (!container) return [];

    return Array.from(
      container.querySelectorAll(".choice.selected")
    ).map(function (el) {
      return el.getAttribute(attr);
    });
  }

  function saveAssessmentState() {
    const financeButton = document.querySelector(
      "[data-finance].selected"
    );

    const state = {
      name: document.getElementById("name").value,
      city: city.value,
      village: village.value,
      stream: stream.value,
      canMove: document.getElementById("canMove").checked,
      gpa: gpa.value,
      skills: selected(skillBox, "data-skill"),
      finance: financeButton ? financeButton.dataset.finance : null,
      currentStep: current
    };

    sessionStorage.setItem(
      "nextStepAssessment",
      JSON.stringify(state)
    );
  }

  function showStep(i) {
    steps.forEach(function (step, idx) {
      step.classList.toggle("hidden", idx !== i);
    });

    bar.style.width = ((i + 1) / steps.length) * 100 + "%";
    stepLabel.textContent = "الخطوة " + (i + 1) + " من " + steps.length;

    prevBtn.classList.toggle("hidden", i === 0);

    nextBtn.textContent =
      i === steps.length - 1
        ? "اعرض التخصصات المناسبة"
        : "التالي";

    saveAssessmentState();
  }

  function restoreChoices(container, attribute, values) {
    if (!container) return;

    container.querySelectorAll(".choice").forEach(function (button) {
      button.classList.toggle(
        "selected",
        values.includes(button.getAttribute(attribute))
      );
    });
  }

  function restoreAssessmentState() {
    const saved = sessionStorage.getItem("nextStepAssessment");

    if (!saved) {
      showStep(0);
      return;
    }

    try {
      const state = JSON.parse(saved);

      document.getElementById("name").value = state.name || "";
      city.value = state.city || "";
      if (city.selectedIndex === -1) city.selectedIndex = 0;
      fillVillages(state.village);
      stream.value = state.stream || "";

      document.getElementById("canMove").checked =
        Boolean(state.canMove);

      gpa.value = state.gpa || 80;
      gpaValue.textContent = Number(gpa.value).toFixed(1);


      restoreChoices(
        skillBox,
        "data-skill",
        state.skills || []
      );

      if (state.finance) {
        document.querySelectorAll("[data-finance]").forEach(function (btn) {
          btn.classList.toggle(
            "selected",
            btn.dataset.finance === state.finance
          );
        });
      }

      if (returnedFromSkills) {
        applySkillTestResults();
      
        if (skillsFilledNote) {
          skillsFilledNote.classList.remove("hidden");
        }
      
        current = 3;
        history.replaceState(null, "", "assess.html");
      } else if (returnedFromDesires) {
        current = 2;
        history.replaceState(null, "", "assess.html");
      } else {
        // فتح اختبار جديد يبدأ من الخطوة الأولى دائمًا.
        current = 0;
      }

      showStep(current);
    } catch (error) {
      console.error("تعذرت استعادة إجابات اختبار التوجيه:", error);
      showStep(0);
    }
  }

  function applySkillTestResults() {
    const raw = sessionStorage.getItem("nextStepSkillResults");
    if (!raw) return;

    let categories;

    try {
      categories = JSON.parse(raw);
    } catch (error) {
      console.error("نتائج اختبار المهارات غير صالحة:", error);
      return;
    }

    if (!Array.isArray(categories)) return;

    /*
      تُطابق رموز A-H مع المهارات بحسب الاسم أو المعرّف.
      إذا لم تتطابق أسماء SKILLS مع أسماء الفئات، لن نحدد
      مهارات عشوائية؛ تبقى الاختيارات السابقة كما هي.
    */
    const categoryNames = {
      A: ["تحليل وحل مشكلات", "تحليل وحل المشكلات", "تحليل", "حل المشكلات"],
      B: ["رياضيات ومنطق", "الرياضيات والمنطق", "رياضيات", "منطق"],
      C: ["تواصل وإقناع", "التواصل والإقناع", "تواصل", "إقناع"],
      D: ["إبداع وتصميم", "الإبداع والتصميم", "إبداع", "تصميم"],
      E: ["قيادة وتنظيم", "القيادة والتنظيم", "قيادة", "تنظيم"],
      F: ["لغات وكتابة", "اللغات والكتابة", "لغات", "كتابة"],
      G: ["عمل تطبيقي وعملي", "العمل التطبيقي والعملي", "عملي", "تطبيقي"],
      H: ["تعاطف ورعاية الآخرين", "التعاطف ورعاية الآخرين", "تعاطف", "رعاية الآخرين"]
    };

    const normalize = function (value) {
      return String(value || "")
        .trim()
        .replace(/[أإآ]/g, "ا")
        .replace(/ة/g, "ه")
        .replace(/\s+/g, " ")
        .toLowerCase();
    };

    const matchedIds = [];

    categories.forEach(function (category) {
      const aliases = (categoryNames[category] || []).map(normalize);

      const match = SKILLS.find(function (skill) {
        const id = normalize(skill.id);
        const label = normalize(skill.label);

        return (
          id === normalize(category) ||
          aliases.includes(label) ||
          aliases.some(function (alias) {
            return alias.length > 2 &&
              (label.includes(alias) || alias.includes(label));
          })
        );
      });

      if (match) matchedIds.push(String(match.id));
    });

    if (matchedIds.length > 0) {
      skillBox.querySelectorAll(".choice").forEach(function (button) {
        button.classList.toggle(
          "selected",
          matchedIds.includes(button.dataset.skill)
        );
      });

      saveAssessmentState();
    } else {
      console.warn(
        "لم تتطابق فئات اختبار المهارات مع عناصر SKILLS في data.js. يلزم ضبط الربط بحسب معرّفات المهارات الفعلية."
      );
    }

    sessionStorage.removeItem("nextStepSkillResults");
  }

  function validate() {
    if (current === 0) {
      if (!document.getElementById("name").value.trim()) {
        alert("اكتب اسمك حتى نخصص النتيجة.");
        return false;
      }

      if (!city.value || !stream.value) {
        alert("اختَر مكان السكن والفرع الدراسي.");
        return false;
      }
    }


    if (current === 3 && selected(skillBox, "data-skill").length === 0) {
      alert("اختر مهارة واحدة على الأقل، أو جرّب اختبار المهارات.");
      return false;
    }

    if (current === 4 && !document.querySelector("[data-finance].selected")) {
      alert("اختَر الوضع المادي المناسب لك.");
      return false;
    }

    return true;
  }

  if (skillsTestLink) {
    skillsTestLink.addEventListener("click", function () {
      saveAssessmentState();
    });
  }

  nextBtn.addEventListener("click", function () {
    if (!validate()) return;

    if (current < steps.length - 1) {
      current += 1;
      showStep(current);
      return;
    }

    finish();
  });

  prevBtn.addEventListener("click", function () {
    if (current > 0) {
      current -= 1;
      showStep(current);
    }
  });

  function finish() {
    const financeButton = document.querySelector("[data-finance].selected");

    const profile = {
      name: document.getElementById("name").value.trim(),
      city: city.value,
      village: village.value,
      stream: stream.value,
      canMove: document.getElementById("canMove").checked,
      gpa: gpa.value,
      // نتيجة اختبار الميول والهوايات {نوع: نسبة}، أو null إذا تخطاه الطالب.
      desires: getDesireResults(),
      skills: selected(skillBox, "data-skill"),
      finance: financeButton ? financeButton.dataset.finance : "medium"
    };

    const matches = matchMajors(profile);

    form.classList.add("hidden");
    stepLabel.classList.add("hidden");
    document.querySelector(".progress").classList.add("hidden");

    const cards = matches.map(function (item) {
      const unis = item.major.universities
        .map(getUniversity)
        .filter(Boolean)
        .map(function (u) {
          // تكلفة الذهاب والعودة يوميًا من سكن الطالب (قريته أو مدينته) إلى هذه الجامعة.
          const cost = getTransportCost(profile.city, profile.village, u.city);
          const transport = cost ? " · مواصلات يومية " + cost.total * 2 + " شيكل" : "";

          return '<span class="pill">' + u.name + " · " + u.city + transport + "</span>";
        })
        .join("");

      const reasons = item.reasons
        .slice(0, 3)
        .map(function (r) {
          return "<li>" + r + "</li>";
        })
        .join("");

      return (
        '<article class="card result-card">' +
        '<div class="score-ring" style="--p:' +
        item.score +
        '"><span>' +
        item.score +
        "%</span></div>" +
        "<div><span class='tag'>" +
        item.major.category +
        "</span><h3>" +
        item.major.icon +
        " " +
        item.major.name +
        "</h3><p class='muted'>" +
        item.major.summary +
        "</p><ul>" +
        reasons +
        "</ul><div class='uni-grid'>" +
        unis +
        "</div></div>" +
        "<div><p class='muted'>حد أدنى تقريبي: " +
        item.major.minGpa +
        "<br>" +
        COST_LABELS[item.major.cost] +
        "<br>" +
        item.major.duration +
        "</p></div></article>"
      );
    }).join("");

    results.classList.remove("hidden");

    results.innerHTML =
      '<div class="wizard-card"><h2>نتائجك يا ' +
      profile.name +
      "</h2><p class='muted'>بناءً على معدل " +
      Number(profile.gpa).toFixed(1) +
      "، فرع " +
      getStreamLabel(profile.stream) +
      "، والسكن في " +
      (profile.village ? profile.village + " (" + profile.city + ")" : profile.city) +
      ". هذه اقتراحات استرشادية.</p><div class='results-list'>" +
      cards +
      '</div><div class="results-actions">' +
      '<button class="btn btn-primary" type="button" id="openTransport">احسب تكلفة المواصلات</button> ' +
      '<button class="btn btn-ghost" type="button" id="restart">إعادة الاختبار</button> ' +
      '<a class="btn btn-ghost" href="majors.html">استكشف كل التخصصات</a>' +
      "</div></div>";

    document.getElementById("restart").addEventListener("click", function () {
      sessionStorage.removeItem("nextStepAssessment");
      sessionStorage.removeItem("nextStepSkillResults");
      window.location.reload();
    });

    document.getElementById("openTransport").addEventListener("click", function () {
      // معرّفة في js/transport.js: تعبّئ الحاسبة بمدينة وقرية الطالب وتعرضها.
      openTransportCalculator(profile);
    });

    setupSaveResult(profile, matches);

    results.scrollIntoView({ behavior: "smooth" });
  }

  // زر "احفظ النتيجة": يحفظ الإجابات والتخصصات المقترحة في حساب الطالب.
  // إذا لم يكن مسجلًا، تُحفظ النتيجة مؤقتًا وتُرسل تلقائيًا بعد تسجيل الدخول (js/auth.js).
  function setupSaveResult(profile, matches) {
    const section = document.getElementById("saveResultSection");
    const button = document.getElementById("saveResultBtn");
    const message = document.getElementById("saveResultMessage");
    const links = document.getElementById("saveResultLinks");
    if (!section || !button) return;

    const payload = {
      answers: profile,
      results: matches.map(function (item) {
        return { major_id: item.major.id, score: item.score, reasons: item.reasons };
      }),
    };

    section.classList.remove("hidden");
    message.classList.add("hidden");
    links.classList.add("hidden");
    button.disabled = false;

    button.onclick = function () {
      if (!Api.getToken()) {
        sessionStorage.setItem("nextStepPendingResult", JSON.stringify(payload));
        message.textContent = "يجب تسجيل الدخول أو إنشاء حساب لحفظ نتيجتك. ستُحفظ تلقائيًا بعد ذلك.";
        message.classList.remove("hidden");
        links.classList.remove("hidden");
        return;
      }

      button.disabled = true;
      Api.post("/assessments", payload)
        .then(function () {
          message.innerHTML = 'تم حفظ النتيجة ✓ <a href="my-results.html">اعرض نتائجي</a>';
          message.classList.remove("hidden");
        })
        .catch(function (error) {
          button.disabled = false;
          message.textContent = error.status === 401
            ? "انتهت جلستك. سجّل الدخول مرة أخرى ثم احفظ النتيجة."
            : "تعذّر حفظ النتيجة. حاول مرة أخرى.";
          message.classList.remove("hidden");
          if (error.status === 401) {
            sessionStorage.setItem("nextStepPendingResult", JSON.stringify(payload));
            links.classList.remove("hidden");
          }
        });
    };
  }

  restoreAssessmentState();

  // طالب مسجَّل: استخدم نتيجتي اختباريه المحفوظتين في حسابه دون إعادتهما.
  syncTestResultsWithAccount()
    .then(function (user) {
      if (!user || !user.profile) return;

      updateDesiresStep();

      const savedSkills = user.profile.skills_result || [];
      if (savedSkills.length && selected(skillBox, "data-skill").length === 0) {
        restoreChoices(skillBox, "data-skill", savedSkills);
        if (skillsFilledNote) skillsFilledNote.classList.remove("hidden");
        saveAssessmentState();
      }
    })
    .catch(function (error) {
      console.error("تعذّر تحميل نتائج الاختبارات المحفوظة:", error);
    });
})();
