/*
 * حاسبة المواصلات في صفحة اختبار التوجيه.
 * الطالب يختار مدينة سكنه، وقريته إن وُجدت، والجامعة؛ ومدينة الجامعة تؤخذ منها تلقائيًا.
 * الأسعار وقاعدة الحساب في data.js: VILLAGES, CITY_ROUTES, IN_CITY_FARE, getTransportCost().
 */
(function () {
  const section = document.getElementById("transportCalculator");
  const from = document.getElementById("transportFrom");
  const village = document.getElementById("transportVillage");
  const to = document.getElementById("transportTo");
  const days = document.getElementById("transportDays");
  const calculateBtn = document.getElementById("transportCalculate");
  const error = document.getElementById("transportError");
  const output = document.getElementById("transportOutput");
  const breakdown = document.getElementById("transportBreakdown");

  if (!section || !from || !village || !to) return;

  function addOption(select, value, label) {
    const opt = document.createElement("option");
    opt.value = value;
    opt.textContent = label;
    select.appendChild(opt);
  }

  // قرى المدينة المختارة؛ القيمة الفارغة = السكن في المدينة نفسها.
  function fillVillages(selectedVillage) {
    village.replaceChildren();
    addOption(village, "", "أسكن في المدينة نفسها");
    getVillages(from.value).forEach(function (v) {
      addOption(village, v.name, v.name);
    });

    village.value = selectedVillage || "";
    if (village.selectedIndex === -1) village.value = "";
  }

  function hideResult() {
    error.classList.add("hidden");
    output.classList.add("hidden");
  }

  function showError(message) {
    error.textContent = message;
    error.classList.remove("hidden");
  }

  function formatPrice(value) {
    return value.toLocaleString("ar", {
      maximumFractionDigits: 2
    }) + " شيكل";
  }

  CITIES.forEach(function (cityName) {
    addOption(from, cityName, cityName);
  });

  UNIVERSITIES.forEach(function (u) {
    addOption(to, u.id, u.city ? u.name + " — " + u.city : u.name);
  });

  fillVillages("");

  from.addEventListener("change", function () {
    fillVillages("");
    hideResult();
  });
  village.addEventListener("change", hideResult);
  to.addEventListener("change", hideResult);

  // يستدعيها assess.js عند الضغط على "احسب تكلفة المواصلات" بعد ظهور النتائج.
  window.openTransportCalculator = function (profile) {
    from.value = profile.city;
    if (from.selectedIndex === -1) from.selectedIndex = 0;
    fillVillages(from.value === profile.city ? profile.village : "");
    hideResult();

    section.classList.remove("hidden");
    section.scrollIntoView({
      behavior: "smooth",
      block: "start"
    });
  };

  calculateBtn.addEventListener("click", function () {
    hideResult();

    const university = getUniversity(Number(to.value));

    if (!university) {
      showError("اختاري الجامعة أو الكلية.");
      return;
    }

    if (!university.city) {
      showError("لا توجد مدينة مسجلة لهذه الجامعة، لذلك لا يمكن حساب التكلفة.");
      return;
    }

    const cost = getTransportCost(from.value, village.value, university.city);

    if (cost === null) {
      showError(
        "لا يوجد سعر مسجل للمسار بين " + from.value + " و" + university.city + " حتى الآن."
      );
      return;
    }

    const oneWay = cost.total;
    const daily = oneWay * 2;
    const weekly = daily * Number(days.value);
    const monthly = weekly * 4;

    document.getElementById("transportOneWay").textContent = formatPrice(oneWay);
    document.getElementById("transportDaily").textContent = formatPrice(daily);
    document.getElementById("transportWeekly").textContent = formatPrice(weekly);
    document.getElementById("transportMonthly").textContent = formatPrice(monthly);

    // تفصيل الذهاب فقط: القرية ← مدينتها، ثم داخل المدينة أو بين المدينتين.
    const parts = [];
    if (village.value) {
      parts.push("من " + village.value + " إلى " + from.value + ": " + formatPrice(cost.village));
    }
    if (from.value === university.city) {
      parts.push("داخل " + from.value + " إلى الجامعة: " + formatPrice(cost.inCity));
    } else {
      parts.push("من " + from.value + " إلى " + university.city + ": " + formatPrice(cost.cityRoute));
    }
    breakdown.textContent = "تفصيل الذهاب فقط — " + parts.join(" + ");

    output.classList.remove("hidden");
  });
})();
