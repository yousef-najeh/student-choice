"use strict";

// الاختبار للمسجَّلين فقط: الزائر يُحوَّل إلى تسجيل الدخول ثم يعود إلى هذه الصفحة (requireLogin في api.js).
const skillsTestAllowed = requireLogin();

// ========================================
// 1. المهارات الثماني
// ========================================

const categories = {
  A: {
    name: "تحليل وحل مشكلات",
    desc: "تميل إلى فهم المشكلات، وتحليل أسبابها، والبحث عن حلول منطقية ومنظمة.",
    majors: ["علوم الحاسوب", "تحليل البيانات", "الأمن السيبراني", "نظم المعلومات", "هندسة البرمجيات"]
  },
  B: {
    name: "رياضيات ومنطق",
    desc: "تستمتع بالأرقام والأنماط والحسابات والتفكير المنطقي.",
    majors: ["الرياضيات", "الإحصاء", "الذكاء الاصطناعي", "العلوم المالية والمصرفية", "المحاسبة"]
  },
  C: {
    name: "تواصل وإقناع",
    desc: "تستطيع التعبير عن أفكارك ومناقشتها، وتستمتع بالتواصل والتفاوض مع الآخرين.",
    majors: ["التسويق", "العلاقات العامة", "القانون", "إدارة الأعمال", "الإعلام"]
  },
  D: {
    name: "إبداع وتصميم",
    desc: "تحب ابتكار الأفكار، وتنسيق العناصر، والتعبير عن أفكارك بطريقة بصرية أو إبداعية.",
    majors: ["التصميم الجرافيكي", "العمارة", "تصميم الوسائط المتعددة", "تصميم تجربة المستخدم", "الفنون التطبيقية"]
  },
  E: {
    name: "قيادة وتنظيم",
    desc: "تميل إلى التخطيط وترتيب الأولويات وتوزيع المهام ومتابعة تحقيق الأهداف.",
    majors: ["إدارة الأعمال", "إدارة المشاريع", "الموارد البشرية", "الإدارة العامة", "ريادة الأعمال"]
  },
  F: {
    name: "لغات وكتابة",
    desc: "تستمتع بالقراءة والكتابة وصياغة الأفكار وتعلّم اللغات والتعبير بالكلمات.",
    majors: ["اللغة الإنجليزية", "الترجمة", "اللغة العربية", "الصحافة والإعلام", "العلاقات العامة"]
  },
  G: {
    name: "عمل تطبيقي وعملي",
    desc: "تفضّل التعلّم بالممارسة وتنفيذ المهام والتعامل مع الأدوات ورؤية نتائج عملك.",
    majors: ["الهندسة", "تكنولوجيا المعلومات", "الشبكات", "الهندسة الكهربائية", "الميكاترونكس"]
  },
  H: {
    name: "تعاطف ورعاية الآخرين",
    desc: "تهتم بمشاعر الناس واحتياجاتهم، وتحب تقديم الدعم والمساعدة لهم.",
    majors: ["التمريض", "علم النفس", "الخدمة الاجتماعية", "التربية", "العلاج الوظيفي"]
  }
};

const order = ["A", "B", "C", "D", "E", "F", "G", "H"];

// ========================================
// 2. أسئلة الاختبار
// ========================================

const questions = [
  {
    text: "عندما تواجه مشكلة صعبة، ماذا تفعل غالبًا؟",
    options: [
      ["أحلل المشكلة وأبحث عن حل منطقي", "A"],
      ["أحسب الاحتمالات وأقارن بينها", "B"],
      ["أناقش المشكلة مع الآخرين", "C"],
      ["أفكر في حل جديد ومختلف", "D"]
    ]
  },
  {
    text: "أي نشاط تستمتع به أكثر في وقت فراغك؟",
    options: [
      ["حل الألغاز والمشكلات", "A"],
      ["حل المسائل والألعاب المنطقية", "B"],
      ["الكتابة أو القراءة", "F"],
      ["تنفيذ شيء بيدي أو تجربة أداة", "G"]
    ]
  },
  {
    text: "أي مهمة تفضّل إنجازها في مشروع مدرسي؟",
    options: [
      ["تحليل المعلومات واستخلاص النتائج", "A"],
      ["إجراء الحسابات ومراجعة الأرقام", "B"],
      ["تقديم المشروع وإقناع الجمهور", "C"],
      ["تصميم العرض وتنسيق شكله", "D"]
    ]
  },
  {
    text: "عندما تعمل ضمن فريق، أي دور يناسبك؟",
    options: [
      ["تنظيم المهام وتوزيع الأدوار", "E"],
      ["تحليل المعلومات وحل المشكلات", "A"],
      ["تشجيع الفريق ومساعدة أفراده", "H"],
      ["شرح الأفكار والتواصل مع الجميع", "C"]
    ]
  },
  {
    text: "أي نشاط تشعر أنك قد تبدع فيه؟",
    options: [
      ["كتابة قصة أو مقال", "F"],
      ["ابتكار تصميم أو فكرة بصرية", "D"],
      ["ترتيب خطة ومتابعة تنفيذها", "E"],
      ["تركيب شيء أو إصلاحه", "G"]
    ]
  },
  {
    text: "ما أكثر شيء يشعرك بالإنجاز؟",
    options: [
      ["إيجاد حل لمشكلة معقدة", "A"],
      ["الوصول إلى نتيجة حسابية صحيحة", "B"],
      ["مساعدة شخص يحتاج إلى الدعم", "H"],
      ["إنجاز عمل ملموس بيدي", "G"]
    ]
  },
  {
    text: "كيف تفضّل تعلّم مهارة جديدة؟",
    options: [
      ["قراءة الشرح والتدرّب على الكتابة", "F"],
      ["تطبيق الخطوات عمليًا", "G"],
      ["مناقشتها مع شخص آخر", "C"],
      ["تجربة أفكار وطرق مختلفة", "D"]
    ]
  },
  {
    text: "أي مهمة تبدو ممتعة بالنسبة لك؟",
    options: [
      ["تحليل بيانات واكتشاف الأنماط", "A"],
      ["حل مسائل رياضية", "B"],
      ["إدارة مشروع وتحقيق أهدافه", "E"],
      ["مساعدة شخص على فهم مشكلة يواجهها", "H"]
    ]
  },
  {
    text: "أي صفة تصفك بصورة أقرب؟",
    options: [
      ["أحب التفكير والتحليل", "A"],
      ["أحب الأرقام والمنطق", "B"],
      ["أحب ابتكار أشياء جديدة", "D"],
      ["أهتم بمشاعر الآخرين", "H"]
    ]
  },
  {
    text: "إذا شاركت في فعالية جامعية، ماذا تختار؟",
    options: [
      ["التحدث أمام الجمهور", "C"],
      ["كتابة المحتوى والإعلانات", "F"],
      ["تنظيم الفعالية ومتابعة تفاصيلها", "E"],
      ["تجهيز الأدوات وتنفيذ الأنشطة", "G"]
    ]
  },
  {
    text: "أي نوع من المشكلات تفضّل التعامل معه؟",
    options: [
      ["مشكلات تحتاج إلى تحليل واستنتاج", "A"],
      ["مسائل تحتاج إلى حسابات دقيقة", "B"],
      ["خلافات تحتاج إلى تفاهم وإقناع", "C"],
      ["مشكلات تتعلق بمساعدة الآخرين", "H"]
    ]
  },
  {
    text: "عندما يكون لديك الكثير من المهام، ماذا تفعل؟",
    options: [
      ["أرتبها حسب الأولوية وأضع خطة", "E"],
      ["أفحص التفاصيل وأحدد المشكلة", "A"],
      ["أكتب قائمة واضحة بالمهام", "F"],
      ["أبدأ بالتنفيذ وأتعلم أثناء العمل", "G"]
    ]
  },
  {
    text: "لو أنشأت مشروعًا خاصًا، أي جانب يجذبك؟",
    options: [
      ["تحليل الأرقام والنتائج", "B"],
      ["التسويق والتواصل مع العملاء", "C"],
      ["تصميم المنتج أو الهوية البصرية", "D"],
      ["تنظيم العمل وإدارة الفريق", "E"]
    ]
  },
  {
    text: "ما الذي تلاحظه عادةً عندما تزور مكانًا جديدًا؟",
    options: [
      ["طريقة عمل الأجهزة والأدوات", "G"],
      ["تصميم المكان وتناسق ألوانه", "D"],
      ["طريقة تعامل الناس مع بعضهم", "H"],
      ["الكتابات واللافتات واللغات", "F"]
    ]
  },
  {
    text: "أي مهارة ترغب في تطويرها أكثر؟",
    options: [
      ["حل المشكلات واتخاذ قرارات منطقية", "A"],
      ["التحدث والتفاوض والإقناع", "C"],
      ["الكتابة والتعبير باللغة", "F"],
      ["التخطيط وقيادة فريق", "E"]
    ]
  },
  {
    text: "عندما تشاهد إعلانًا، ما الذي يجذب انتباهك؟",
    options: [
      ["الفكرة وطريقة التصميم", "D"],
      ["الكلمات والرسالة المكتوبة", "F"],
      ["طريقة التأثير في الجمهور", "C"],
      ["الأرقام والمعلومات التي يعرضها", "B"]
    ]
  },
  {
    text: "أي إنجاز يسعدك أكثر؟",
    options: [
      ["الوصول إلى نتيجة علمية دقيقة", "B"],
      ["قيادة فريق لتحقيق هدف مشترك", "E"],
      ["مساعدة شخص على تجاوز صعوبة", "H"],
      ["صناعة شيء أو إصلاحه بنجاح", "G"]
    ]
  },
  {
    text: "عندما تعمل تحت ضغط الوقت، ما الذي يساعدك؟",
    options: [
      ["تحليل الخيارات واختيار الأنسب", "A"],
      ["تنظيم الوقت وترتيب الأولويات", "E"],
      ["التحدث مع الآخرين وطلب التعاون", "C"],
      ["البدء بالتنفيذ خطوة بخطوة", "G"]
    ]
  },
  {
    text: "أي موضوع يمكن أن يشد اهتمامك لفترة طويلة؟",
    options: [
      ["التكنولوجيا وحل المشكلات", "A"],
      ["الرياضيات والأنماط والأرقام", "B"],
      ["الفن والتصميم والأفكار الإبداعية", "D"],
      ["الإنسان ومشاعره واحتياجاته", "H"]
    ]
  },
  {
    text: "أي نوع من الأعمال تتمنى أن تمارسه مستقبلًا؟",
    options: [
      ["كتابة النصوص أو الترجمة", "F"],
      ["التخطيط وإدارة المشروعات", "E"],
      ["تنفيذ التجارب أو الأعمال العملية", "G"],
      ["التواصل مع الناس وتقديم الدعم لهم", "H"]
    ]
  }
];

// ========================================
// 3. عناصر الصفحة وحالة الاختبار
// ========================================

let current = 0;
let answers = Array(questions.length).fill(null);

const intro = document.querySelector("#intro-screen");
const quiz = document.querySelector("#quiz-screen");
const result = document.querySelector("#result-screen");

const questionTitle = document.querySelector("#question-title");
const progressBar = document.querySelector("#progress-bar");
const progressTrack = document.querySelector("#progress-track");
const optionsList = document.querySelector("#options-list");
const alertBox = document.querySelector("#quiz-alert");
const nextButton = document.querySelector("#next-btn");
const backButton = document.querySelector("#back-btn");
const startButton = document.querySelector("#start-btn");

function showScreen(screen) {
  [intro, quiz, result].forEach((item) => {
    if (item) item.classList.add("hidden");
  });

  if (screen) {
    screen.classList.remove("hidden");
  }

  window.scrollTo({ top: 0, behavior: "smooth" });
}

// ========================================
// 4. عرض السؤال الحالي
// ========================================

function renderQuestion() {
  const question = questions[current];
  const stepLabel = document.querySelector("#step-label");

  if (!question || !optionsList || !questionTitle) {
    console.error("تعذّر العثور على عناصر السؤال في HTML.");
    return;
  }

  questionTitle.textContent = question.text;

  if (stepLabel) {
    stepLabel.textContent = `السؤال ${current + 1} من ${questions.length}`;
  }

  if (progressBar) {
    progressBar.style.width =
      `${((current + 1) / questions.length) * 100}%`;
  }

  if (progressTrack) {
    progressTrack.setAttribute("aria-valuemax", String(questions.length));
    progressTrack.setAttribute("aria-valuenow", String(current + 1));
  }

  if (backButton) {
    backButton.disabled = current === 0;
  }

  if (nextButton) {
    nextButton.textContent =
      current === questions.length - 1 ? "عرض النتيجة ←" : "التالي ←";
  }

  if (alertBox) {
    alertBox.textContent = "";
  }

  optionsList.replaceChildren();

  question.options.forEach(([label, category], index) => {
    const button = document.createElement("button");
    const selected = answers[current] === category;

    button.type = "button";
    button.className = "skills-option";
    button.setAttribute("role", "radio");
    button.setAttribute("aria-checked", String(selected));

    if (selected) {
      button.classList.add("selected");
    }

    const letter = document.createElement("span");
    letter.className = "skills-option-letter";
    letter.textContent = ["أ", "ب", "ج", "د"][index];

    const copy = document.createElement("span");
    copy.className = "skills-option-copy";
    copy.textContent = label;

    const check = document.createElement("span");
    check.className = "skills-option-check";
    check.textContent = selected ? "✓" : "";

    button.append(letter, copy, check);

    button.addEventListener("click", () => {
      answers[current] = category;

      optionsList.querySelectorAll(".skills-option").forEach((option) => {
        const isSelected = option === button;

        option.classList.toggle("selected", isSelected);
        option.setAttribute("aria-checked", String(isSelected));

        const mark = option.querySelector(".skills-option-check");
        if (mark) {
          mark.textContent = isSelected ? "✓" : "";
        }
      });

      if (alertBox) {
        alertBox.textContent = "";
      }
    });

    optionsList.appendChild(button);
  });
}

// ========================================
// 5. بدء الاختبار وإعادة تشغيله
// ========================================

function startQuiz() {
  if (!skillsTestAllowed) return;

  current = 0;
  answers = Array(questions.length).fill(null);

  if (!quiz || !optionsList || !questionTitle) {
    console.error(
      "تعذّر بدء الاختبار: تأكدي من وجود quiz-screen وoptions-list وquestion-title في HTML."
    );
    return;
  }

  showScreen(quiz);
  renderQuestion();
}

// ========================================
// 6. حساب النتائج
// ========================================

function calculateResults() {
  const scores = Object.fromEntries(
    order.map((category) => [
      category,
      { chosen: 0, available: 0 }
    ])
  );

  questions.forEach((question, questionIndex) => {
    question.options.forEach(([, category]) => {
      if (scores[category]) {
        scores[category].available++;
      }
    });

    const answer = answers[questionIndex];

    if (answer && scores[answer]) {
      scores[answer].chosen++;
    }
  });

  return order
    .map((category) => {
      const item = scores[category];

      return {
        category,
        score: item.chosen,
        available: item.available,
        percentage: item.available
          ? Math.round((item.chosen / item.available) * 100)
          : 0
      };
    })
    .sort(
      (a, b) =>
        b.percentage - a.percentage ||
        b.score - a.score ||
        order.indexOf(a.category) - order.indexOf(b.category)
    );
}

// ========================================
// 7. إنشاء بطاقة المهارة
// ========================================

function createSkillCard(item, rank) {
  const data = categories[item.category];
  const card = document.createElement("article");

  card.className = "skills-result-card";

  const badge = document.createElement("span");
  badge.className = "skills-result-rank";
  badge.textContent = `المهارة ${rank}`;

  const title = document.createElement("h3");
  title.className = "skills-result-name";
  title.textContent = data.name;

  const description = document.createElement("p");
  description.className = "skills-result-desc";
  description.textContent = data.desc;

  const score = document.createElement("p");
  score.className = "skills-result-score";
  score.textContent =
    `اخترت هذه المهارة ${item.score} مرة من أصل ${questions.length} سؤالًا`;

  const track = document.createElement("div");
  track.className = "skills-result-track";
  track.setAttribute("role", "progressbar");
  track.setAttribute("aria-label", data.name);
  track.setAttribute("aria-valuemin", "0");
  track.setAttribute("aria-valuemax", "100");
  track.setAttribute("aria-valuenow", String(item.percentage));

  const fill = document.createElement("div");
  fill.className = "skills-result-fill";
  fill.style.width = `${item.percentage}%`;

  track.appendChild(fill);

  const percent = document.createElement("span");
  percent.className = "skills-result-percent";
  percent.textContent = `${item.percentage}%`;

  card.append(badge, title, description, score, track, percent);

  return card;
}

// ========================================
// 8. عرض مقارنة المهارات الثماني
// ========================================

function renderAllSkills(scores) {
  const container = document.querySelector("#all-skills");
  if (!container) return;

  container.replaceChildren();

  const heading = document.createElement("h3");
  heading.className = "skills-chart-heading";
  heading.textContent = "مقارنة المهارات الثماني";

  const introText = document.createElement("p");
  introText.className = "skills-chart-intro";
  introText.textContent =
    "تعرض النسبة مدى اختيارك لكل مهارة مقارنة بالمرات التي ظهرت فيها ضمن الخيارات.";

  const chart = document.createElement("div");
  chart.className = "skills-chart";

  scores.forEach((item, index) => {
    const data = categories[item.category];
    if (!data) return;

    const row = document.createElement("div");
    row.className = "skills-chart-row";

    if (index < 3) {
      row.classList.add("skills-chart-top");
    }

    const topLine = document.createElement("div");
    topLine.className = "skills-chart-topline";

    const name = document.createElement("span");
    name.className = "skills-chart-name";
    name.textContent = data.name;

    const value = document.createElement("strong");
    value.className = "skills-chart-value";
    value.textContent = `${item.percentage}%`;

    topLine.append(name, value);

    const track = document.createElement("div");
    track.className = "skills-chart-track";
    track.setAttribute("role", "progressbar");
    track.setAttribute("aria-label", data.name);
    track.setAttribute("aria-valuemin", "0");
    track.setAttribute("aria-valuemax", "100");
    track.setAttribute("aria-valuenow", String(item.percentage));

    const fill = document.createElement("div");
    fill.className = "skills-chart-fill";
    fill.style.width = `${item.percentage}%`;

    track.appendChild(fill);
    row.append(topLine, track);
    chart.appendChild(row);
  });

  container.append(heading, introText, chart);
}

// ========================================
// 9. عرض التخصصات المرتبطة بالمهارات
// ========================================

function renderRelatedMajors(topSkills) {
  const container = document.querySelector("#related-majors");
  if (!container) return;

  container.replaceChildren();

  const heading = document.createElement("h3");
  heading.className = "skills-major-heading";
  heading.textContent = "تخصصات تستحق الاستكشاف";

  const description = document.createElement("p");
  description.className = "skills-major-intro";
  description.textContent =
    "هذه أمثلة لتخصصات ترتبط بمهاراتك الأعلى. اختَر ما يثير اهتمامك، ثم تحقّق من شروط القبول والجامعة المناسبة.";

  const list = document.createElement("div");
  list.className = "skills-major-list";

  const seen = new Set();

  topSkills.forEach((item) => {
    const data = categories[item.category];
    if (!data) return;

    data.majors.forEach((major) => {
      if (seen.has(major)) return;

      seen.add(major);

      const chip = document.createElement("span");
      chip.className = "skills-major-chip";
      chip.textContent = major;

      list.appendChild(chip);
    });
  });

  container.append(heading, description, list);
}

// ========================================
// 10. عرض النتائج النهائية
// ========================================


function showResults() {
    const scores = calculateResults();
    const topContainer = document.querySelector("#top-skills");
  
    if (topContainer) {
      topContainer.replaceChildren();
  
      scores.slice(0, 3).forEach((item, index) => {
        topContainer.appendChild(createSkillCard(item, index + 1));
      });
    }
  
    renderAllSkills(scores);
    renderRelatedMajors(scores.slice(0, 3));
  
    const resultLead = document.querySelector("#result-lead");
  
    if (resultLead) {
      const topSkill = categories[scores[0].category];
  
      resultLead.textContent =
        `تُظهر إجاباتك ميلًا إلى مهارة ${topSkill.name}. يمكنك استكشاف بقية النتائج أدناه.`;
    }
  
    // حفظ رموز أعلى ثلاث مهارات لنقلها إلى الخطوة الرابعة
    sessionStorage.setItem(
      "nextStepSkillResults",
      JSON.stringify(scores.slice(0, 3).map((item) => item.category))
    );
  
    // النتيجة كاملة برموز SKILLS في data.js (وهي بترتيب A-H نفسه): أعلى ثلاث مهارات ونسبة كل مهارة.
    // تُحفظ في الجلسة وفي حساب الطالب المسجَّل؛ وإن سجّل دخوله لاحقًا حُفظت حينها (syncTestResultsWithAccount).
    const skillId = (category) => (SKILLS[order.indexOf(category)] || {}).id;
    const fullResult = {
      top: scores.slice(0, 3).map((item) => skillId(item.category)).filter(Boolean),
      percents: Object.fromEntries(
        scores.filter((item) => skillId(item.category)).map((item) => [skillId(item.category), item.percentage])
      )
    };

    setSkillResults(fullResult);
    saveTestResultsToAccount({ skills: fullResult });

    // حفظ أن الطالب رجع من اختبار المهارات
    sessionStorage.setItem("nextStepReturnToSkills", "true");
  
    const actions = document.querySelector("#result-actions");
  
    if (actions) {
      actions.replaceChildren();
  
      const continueButton = document.createElement("a");
      continueButton.className = "skills-continue-btn";

      // ?from=profile: فُتح الاختبار من صفحة ملفي، فيعود إليها بدل اختبار التوجيه.
      if (new URLSearchParams(window.location.search).get("from") === "profile") {
        continueButton.href = "profile.html";
        continueButton.textContent = "العودة إلى ملفي ←";
      } else {
        continueButton.href = "assess.html?from=skills-test";
        continueButton.textContent = "العودة إلى المهارات ومتابعة التوجيه ←";
      }
  
      const restartButton = document.createElement("button");
      restartButton.type = "button";
      restartButton.className = "skills-restart-btn";
      restartButton.textContent = "إعادة اختبار المهارات";
  
      restartButton.addEventListener("click", function () {
        sessionStorage.removeItem("nextStepSkillResults");
        sessionStorage.removeItem("nextStepReturnToSkills");
        startQuiz();
      });
  
      actions.append(continueButton, restartButton);
    }
  
    if (result) {
      showScreen(result);
    } else {
      console.error("لم يتم العثور على result-screen في HTML.");
    }
  }
  

// ========================================
// 11. ربط أزرار التالي والسابق
// ========================================

if (nextButton) {
  nextButton.addEventListener("click", () => {
    if (!answers[current]) {
      if (alertBox) {
        alertBox.textContent =
          "اختاري إجابة واحدة أولًا حتى نقدر نكمل معك.";
      }

      optionsList?.querySelector(".skills-option")?.focus();
      return;
    }

    if (current < questions.length - 1) {
      current++;
      renderQuestion();
    } else {
      showResults();
    }
  });
}

if (backButton) {
  backButton.addEventListener("click", () => {
    if (current > 0) {
      current--;
      renderQuestion();
    }
  });
}

// ========================================
// 12. ربط زر بدء الاختبار
// ========================================

if (startButton) {
  startButton.addEventListener("click", startQuiz);
} else {
  console.error(
    "لم يتم العثور على زر start-btn. تأكدي من وجود id=\"start-btn\" في HTML."
  );
}

// ========================================
// 13. فحص عناصر الصفحة عند التحميل
// ========================================

if (!intro) {
  console.warn("عنصر intro-screen غير موجود في HTML.");
}

if (!quiz) {
  console.error("عنصر quiz-screen غير موجود في HTML.");
}

if (!result) {
  console.warn("عنصر result-screen غير موجود في HTML.");
}