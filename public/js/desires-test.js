/*
 * اختبار الميول والهوايات (اختياري): يقيس ما يحبه الطالب ويتمنى أن يعمل فيه، لا ما يتقنه.
 *
 * جزءان:
 *   1) 20 عبارة (اثنتان لكل نوع ميل) تُقيَّم من 0 إلى 3.
 *   2) قائمة هوايات (ثلاث لكل نوع ميل)، كل هواية مختارة = نقطتان لكل نوع مرتبط بها.
 * فأقصى نقاط أي نوع = 2×3 + 3×2 = 12، ونسبته = نقاطه ÷ 12.
 *
 * النتيجة {نوع الميل: نسبة} تُحفظ في الجلسة (setDesireResults في app.js) وفي حساب الطالب
 * المسجَّل، ويستخدمها scoreMajor في اختبار التوجيه. أنواع الميول DESIRES تأتي من data.js.
 *
 * يتطلب تسجيل الدخول.
 *
 * ?from=assess  قادم من الخطوة 3 في اختبار التوجيه، فيعود إليها.
 * ?from=profile قادم من صفحة ملفي، فيعود إليها.
 */
(function () {
  "use strict";

  // الاختبار للمسجَّلين فقط: الزائر يُحوَّل إلى تسجيل الدخول ثم يعود إلى هذه الصفحة (requireLogin في api.js).
  if (!requireLogin()) return;

  const RATINGS = ["لا أبدًا", "قليلًا", "نعم", "جدًا"];
  const MAX_RATING = RATINGS.length - 1;
  const HOBBY_POINTS = 2;
  const PER_SCREEN = 5;

  // [العبارة، نوع الميل]. الترتيب: عبارة أولى لكل نوع ثم الثانية، فلا تظهر عبارتا النوع في الشاشة نفسها.
  const STATEMENTS = [
    ["أتمنى أن يكون عملي في علاج الناس أو العناية بصحتهم", "care"],
    ["أحب أن أرى شيئًا بنيته أو ركّبته بيدي يعمل أمامي", "build"],
    ["أحب القراءة والكتابة وأجد نفسي بين الكتب", "words"],
    ["أحلم بأن يكون لي مشروعي الخاص يومًا ما", "trade"],
    ["أرتاح في الطبيعة وبين النباتات والحيوانات", "nature"],

    ["أحب قضاء وقتي على الحاسوب أتعلم برامج وتطبيقات جديدة", "digital"],
    ["أحب أن أشرح للآخرين وأراهم يتعلمون مني", "teach"],
    ["أحب أن أعرف لماذا تحدث الأشياء في الطبيعة والجسم والكون", "discover"],
    ["أحب أن أعبّر عن نفسي بالرسم أو التصميم أو التصوير", "create"],
    ["أحب متابعة الأخبار وقضايا المجتمع والنقاش فيها", "justice"],

    ["يهمّني عالم المال والبيع والشراء وكيف تربح الشركات", "trade"],
    ["أشعر بالرضا عندما أقف بجانب شخص مريض أو محتاج", "care"],
    ["يهمّني أن أحافظ على البيئة والأرض والزراعة", "nature"],
    ["يشدّني عالم الآلات والمباني والسيارات وكيف تُصنع", "build"],
    ["أستمتع بتعلّم اللغات والتعرّف على ثقافات أخرى", "words"],

    ["أتمنى أن أدافع عن حقوق الناس وأغيّر شيئًا في مجتمعي", "justice"],
    ["أتمنى أن أصنع تطبيقًا أو لعبة أو موقعًا خاصًا بي", "digital"],
    ["أتمنى أن يكون في عملي مساحة للخيال والأفكار الجديدة", "create"],
    ["أتخيل نفسي أعمل مع الأطفال أو الطلاب", "teach"],
    ["أستمتع بالتجارب العلمية ومتابعة الاكتشافات الجديدة", "discover"]
  ];

  // [الهواية، أنواع الميول المرتبطة بها]. لكل نوع ثلاث هوايات بالضبط.
  const HOBBIES = [
    ["الرسم أو الخط", ["create"]],
    ["التصوير والمونتاج", ["create", "digital"]],
    ["ألعاب الفيديو", ["digital"]],
    ["البرمجة وتجربة التطبيقات", ["digital"]],
    ["تصليح الأجهزة أو فكّها وتركيبها", ["build"]],
    ["النجارة والأشغال اليدوية", ["build", "create"]],
    ["السيارات والميكانيك", ["build"]],
    ["القراءة", ["words"]],
    ["كتابة القصص أو الخواطر", ["words"]],
    ["تعلّم اللغات ومتابعة محتوى بلغات أخرى", ["words"]],
    ["الزراعة والعناية بالنباتات", ["nature"]],
    ["تربية الحيوانات", ["nature"]],
    ["الرحلات والمشي في الطبيعة", ["nature"]],
    ["التطوع ومساعدة الناس", ["care", "justice"]],
    ["الإسعاف الأولي والاهتمام بالصحة", ["care"]],
    ["العناية بالأطفال أو كبار السن في العائلة", ["care", "teach"]],
    ["تدريس الإخوة أو الزملاء", ["teach"]],
    ["قيادة الأنشطة الكشفية أو المدرسية", ["teach"]],
    ["البيع والشراء أو مشروع صغير", ["trade"]],
    ["متابعة الأسواق والادخار والتخطيط للمال", ["trade"]],
    ["تنظيم الفعاليات والمناسبات", ["trade"]],
    ["المناظرات والنقاش", ["justice"]],
    ["متابعة الأخبار والوثائقيات السياسية والتاريخية", ["justice"]],
    ["التجارب والوثائقيات العلمية", ["discover"]],
    ["الألغاز والشطرنج", ["discover"]],
    ["الفلك ومراقبة النجوم", ["discover"]]
  ];

  const from = new URLSearchParams(window.location.search).get("from");

  const statementScreens = Math.ceil(STATEMENTS.length / PER_SCREEN);
  const totalScreens = statementScreens + 1; // + شاشة الهوايات

  let screen = 0;
  let ratings = Array(STATEMENTS.length).fill(null);
  let hobbies = new Set();

  const $ = function (id) {
    return document.getElementById(id);
  };

  const intro = $("intro-screen");
  const quiz = $("quiz-screen");
  const result = $("result-screen");
  const rateList = $("rate-list");
  const hobbyList = $("hobby-list");
  const alertBox = $("quiz-alert");
  const nextButton = $("next-btn");
  const backButton = $("back-btn");

  function show(section) {
    [intro, quiz, result].forEach(function (item) {
      item.classList.toggle("hidden", item !== section);
    });
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  // ---------- الحساب ----------

  // {نوع الميل: نسبة 0-100} من إجابات الطالب.
  function calculate() {
    const points = {};
    const max = {};
    DESIRES.forEach(function (d) {
      points[d.id] = 0;
      max[d.id] = 0;
    });

    STATEMENTS.forEach(function (statement, index) {
      const type = statement[1];
      if (!(type in points)) return;
      points[type] += ratings[index] || 0;
      max[type] += MAX_RATING;
    });

    HOBBIES.forEach(function (hobby, index) {
      hobby[1].forEach(function (type) {
        if (!(type in points)) return;
        if (hobbies.has(index)) points[type] += HOBBY_POINTS;
        max[type] += HOBBY_POINTS;
      });
    });

    const percents = {};
    DESIRES.forEach(function (d) {
      percents[d.id] = max[d.id] ? Math.round((points[d.id] / max[d.id]) * 100) : 0;
    });
    return percents;
  }

  // ---------- العرض ----------

  function renderStatements() {
    const start = screen * PER_SCREEN;

    $("quiz-title").textContent = "إلى أي حد تشبهك هذه العبارات؟";
    $("quiz-hint").textContent = "اختر لكل عبارة الدرجة الأقرب إلى شعورك الحقيقي.";
    hobbyList.classList.add("hidden");
    rateList.classList.remove("hidden");
    rateList.replaceChildren();

    STATEMENTS.slice(start, start + PER_SCREEN).forEach(function (statement, offset) {
      const index = start + offset;

      const item = document.createElement("div");
      item.className = "rate-item";
      item.dataset.index = String(index);

      const text = document.createElement("p");
      text.className = "rate-text";
      text.id = "statement-" + index;
      text.textContent = statement[0];

      const options = document.createElement("div");
      options.className = "rate-options";
      options.setAttribute("role", "radiogroup");
      options.setAttribute("aria-labelledby", text.id);

      RATINGS.forEach(function (label, value) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "rate-btn" + (ratings[index] === value ? " selected" : "");
        button.setAttribute("role", "radio");
        button.setAttribute("aria-checked", String(ratings[index] === value));
        button.textContent = label;

        button.addEventListener("click", function () {
          ratings[index] = value;
          item.classList.remove("missing");
          alertBox.textContent = "";
          options.querySelectorAll(".rate-btn").forEach(function (other) {
            other.classList.toggle("selected", other === button);
            other.setAttribute("aria-checked", String(other === button));
          });
        });

        options.appendChild(button);
      });

      item.append(text, options);
      rateList.appendChild(item);
    });
  }

  function renderHobbies() {
    $("quiz-title").textContent = "ما الهوايات والأنشطة التي تستمتع بها؟";
    $("quiz-hint").textContent = "اختر كل ما تحب أن تقضي وقتك فيه، حتى لو لم تكن ماهرًا فيه. يمكنك ترك القائمة فارغة.";
    rateList.classList.add("hidden");
    hobbyList.classList.remove("hidden");
    hobbyList.replaceChildren();

    HOBBIES.forEach(function (hobby, index) {
      const button = document.createElement("button");
      button.type = "button";
      button.className = "choice" + (hobbies.has(index) ? " selected" : "");
      button.setAttribute("aria-pressed", String(hobbies.has(index)));
      button.textContent = hobby[0];

      button.addEventListener("click", function () {
        if (hobbies.has(index)) hobbies.delete(index);
        else hobbies.add(index);
        button.classList.toggle("selected", hobbies.has(index));
        button.setAttribute("aria-pressed", String(hobbies.has(index)));
      });

      hobbyList.appendChild(button);
    });
  }

  function renderScreen() {
    const onHobbies = screen === statementScreens;

    $("progress-bar").style.width = ((screen + 1) / totalScreens) * 100 + "%";
    $("step-label").textContent = onHobbies
      ? "الجزء الثاني: الهوايات"
      : "الجزء الأول: العبارات — " + (screen + 1) + " من " + statementScreens;

    backButton.disabled = screen === 0;
    nextButton.textContent = onHobbies ? "عرض النتيجة" : "التالي";
    alertBox.textContent = "";

    if (onHobbies) renderHobbies();
    else renderStatements();

    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  // كل عبارات الشاشة الحالية يجب أن تُقيَّم قبل الانتقال؛ تُعلَّم الناقصة.
  function screenIsComplete() {
    if (screen === statementScreens) return true;

    let complete = true;
    rateList.querySelectorAll(".rate-item").forEach(function (item) {
      const missing = ratings[Number(item.dataset.index)] === null;
      item.classList.toggle("missing", missing);
      if (missing) complete = false;
    });
    return complete;
  }

  function addAction(container, tag, text, className, href) {
    const el = document.createElement(tag);
    el.className = className;
    el.textContent = text;
    if (tag === "a") el.href = href;
    else el.type = "button";
    container.appendChild(el);
    return el;
  }

  function showResult() {
    const percents = calculate();
    const ranked = rankDesires(percents);

    setDesireResults(percents);

    $("result-lead").textContent = ranked[0].percent > 0
      ? "أقوى ميولك: " + ranked.slice(0, 3).filter(function (item) { return item.percent > 0; }).map(function (item) { return item.label; }).join("، ") + "."
      : "لم تظهر إجاباتك ميلًا واضحًا إلى مجال معيّن. يمكنك إعادة الاختبار متى شئت.";

    renderDesireBars($("result-bars"), percents);

    const saved = $("result-saved");
    saved.textContent = "";
    saveTestResultsToAccount({ desires: percents }).then(function (ok) {
      saved.textContent = ok
        ? "تم حفظ النتيجة في حسابك ✓"
        : "النتيجة محفوظة لهذه الجلسة فقط. سجّل الدخول لتبقى في حسابك.";
    });

    const actions = $("result-actions");
    actions.replaceChildren();

    if (from === "profile") {
      addAction(actions, "a", "العودة إلى ملفي", "btn btn-primary", "profile.html");
    } else if (from === "assess") {
      addAction(actions, "a", "العودة إلى اختبار التوجيه ←", "btn btn-primary", "assess.html?from=desires-test");
    } else {
      addAction(actions, "a", "ابدأ اختبار التوجيه ←", "btn btn-primary", "assess.html");
    }

    addAction(actions, "button", "إعادة الاختبار", "btn btn-ghost").addEventListener("click", start);

    show(result);
  }

  function start() {
    screen = 0;
    ratings = Array(STATEMENTS.length).fill(null);
    hobbies = new Set();
    show(quiz);
    renderScreen();
  }

  // ---------- الأزرار ----------

  nextButton.addEventListener("click", function () {
    if (!screenIsComplete()) {
      alertBox.textContent = "قيّم كل العبارات في هذه الصفحة أولًا.";
      const first = rateList.querySelector(".rate-item.missing");
      if (first) first.scrollIntoView({ behavior: "smooth", block: "center" });
      return;
    }

    if (screen < totalScreens - 1) {
      screen += 1;
      renderScreen();
    } else {
      showResult();
    }
  });

  backButton.addEventListener("click", function () {
    if (screen > 0) {
      screen -= 1;
      renderScreen();
    }
  });

  $("start-btn").addEventListener("click", start);

  const backLink = $("back-link");
  if (from === "profile") {
    backLink.href = "profile.html";
    backLink.textContent = "العودة إلى ملفي";
  } else if (from === "assess") {
    backLink.href = "assess.html?from=desires-test";
    backLink.textContent = "العودة إلى اختبار التوجيه";
  } else {
    backLink.textContent = "العودة للرئيسية";
  }
})();
