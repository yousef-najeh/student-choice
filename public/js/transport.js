
(function () {
    const from = document.getElementById("transportFrom");
    const to = document.getElementById("transportTo");
    const days = document.getElementById("transportDays");
    const calculateBtn = document.getElementById("transportCalculate");
    const error = document.getElementById("transportError");
    const output = document.getElementById("transportOutput");
  
    // أسعار تجريبية باتجاه واحد بالشيكل.
    // يجب التحقق من الأسعار الفعلية قبل اعتمادها.
    const routePrices = {
      "نابلس|طولكرم": 8,
      "نابلس|جنين": 12,
      "نابلس|رام الله": 10,
      "نابلس|الخليل": 15,
      "نابلس|بيت لحم": 14,
      "طولكرم|جنين": 10,
      "طولكرم|رام الله": 12,
      "طولكرم|الخليل": 18,
      "طولكرم|بيت لحم": 16,
      "جنين|رام الله": 18,
      "جنين|الخليل": 22,
      "جنين|بيت لحم": 20,
      "رام الله|الخليل": 15,
      "رام الله|بيت لحم": 7,
      "الخليل|بيت لحم": 8
    };
  
    function getOneWayPrice(cityA, cityB) {
      if (cityA === cityB) return null;
  
      const direct = cityA + "|" + cityB;
      const reverse = cityB + "|" + cityA;
  
      if (Object.hasOwn(routePrices, direct)) return routePrices[direct];
      if (Object.hasOwn(routePrices, reverse)) return routePrices[reverse];
  
      return null;
    }
  
    function formatPrice(value) {
      return value.toLocaleString("ar", {
        maximumFractionDigits: 2
      }) + " شيكل";
    }
  
    calculateBtn.addEventListener("click", function () {
      error.classList.add("hidden");
      output.classList.add("hidden");
  
      const oneWay = getOneWayPrice(from.value, to.value);
  
      if (oneWay === null) {
        error.textContent = from.value === to.value
          ? "اختاري مدينتين مختلفتين لحساب التكلفة."
          : "لا يوجد سعر مسجل لهذا المسار حتى الآن.";
        error.classList.remove("hidden");
        return;
      }
  
      const daily = oneWay * 2;
      const weekly = daily * Number(days.value);
      const monthly = weekly * 4;
  
      document.getElementById("transportOneWay").textContent =
        formatPrice(oneWay);
  
      document.getElementById("transportDaily").textContent =
        formatPrice(daily);
  
      document.getElementById("transportWeekly").textContent =
        formatPrice(weekly);
  
      document.getElementById("transportMonthly").textContent =
        formatPrice(monthly);
  
      output.classList.remove("hidden");
    });
  })();
  