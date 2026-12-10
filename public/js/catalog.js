// تفاصيل التخصص في جامعة معيّنة (السعر، الساعات، معدل القبول، رابط القبول) إن كانت معروفة.
function offeringDetails(major, university) {
  const o = (major.offerings || []).find(function (x) {
    return x.university === university.id;
  });
  if (!o) return "";

  const parts = [];
  if (o.price !== null) parts.push("سعر الساعة " + o.price + (o.currency === "ILS" ? " شيكل" : " دينار"));
  if (o.hours !== null) parts.push(o.hours + " ساعة معتمدة");
  if (o.admissionAverage !== null) parts.push("معدل القبول " + o.admissionAverage);
  let html = parts.length ? "<br><span class='muted'>" + parts.join(" · ") + "</span>" : "";
  if (o.link) html += " <a href='" + o.link + "' target='_blank' rel='noopener'>رابط القبول</a>";
  return html;
}

(function () {
  const majorGrid = document.getElementById("majorGrid");
  const uniGrid = document.getElementById("uniGrid");

  if (majorGrid) {
    const filters = document.getElementById("filters");
    const search = document.getElementById("search");
    const cats = ["الكل"].concat(
      Array.from(
        new Set(
          MAJORS.map(function (m) {
            return m.category;
          })
        )
      )
    );
    let current = "الكل";

    cats.forEach(function (cat) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.textContent = cat;
      if (cat === "الكل") btn.classList.add("active");
      btn.addEventListener("click", function () {
        current = cat;
        Array.from(filters.children).forEach(function (b) {
          b.classList.toggle("active", b.textContent === cat);
        });
        draw();
      });
      filters.appendChild(btn);
    });

    function draw() {
      const q = (search.value || "").trim();
      majorGrid.innerHTML = "";
      MAJORS.filter(function (m) {
        const catOk = current === "الكل" || m.category === current;
        const text = (m.name + m.summary + m.category).indexOf(q) !== -1;
        return catOk && text;
      }).forEach(function (m) {
        const card = document.createElement("article");
        card.className = "card major-card";
        card.innerHTML =
          '<div class="icon">' +
          m.icon +
          "</div><span class='tag'>" +
          m.category +
          "</span><h3>" +
          m.name +
          "</h3><p class='muted'>" +
          m.summary +
          "</p><p class='muted'>معدل تقريبي: " +
          m.minGpa +
          " · " +
          m.duration +
          "</p>";
        card.addEventListener("click", function () {
          const unis = m.universities
            .map(getUniversity)
            .filter(Boolean)
            .map(function (u) {
              return "<li>" + u.name + " — " + u.city + offeringDetails(m, u) + "</li>";
            })
            .join("");
          openModal(
            "<h2>" +
              m.icon +
              " " +
              m.name +
              "</h2><p>" +
              m.summary +
              "</p><p class='muted'>" +
              COST_LABELS[m.cost] +
              " · فروع مناسبة: " +
              m.streams.map(getStreamLabel).join("، ") +
              "</p><p><strong>مسارات مهنية:</strong> " +
              m.careers.join("، ") +
              "</p><p><strong>جامعات تقدّم التخصص:</strong></p><ul>" +
              unis +
              "</ul><button class='btn btn-primary' type='button' onclick='closeModal()'>إغلاق</button>"
          );
        });
        majorGrid.appendChild(card);
      });
    }

    search.addEventListener("input", draw);
    draw();
  }

  if (uniGrid) {
    const filterBar = document.getElementById("uniFilters");
    let region = "all";
    filterBar.addEventListener("click", function (e) {
      const btn = e.target.closest("button[data-region]");
      if (!btn) return;
      region = btn.dataset.region;
      Array.from(filterBar.querySelectorAll("button")).forEach(function (b) {
        b.classList.toggle("active", b === btn);
      });
      drawUnis();
    });

    function drawUnis() {
      uniGrid.innerHTML = "";
      UNIVERSITIES.filter(function (u) {
        return region === "all" || u.region === region;
      }).forEach(function (u) {
        const card = document.createElement("article");
        card.className = "card uni-card";
        card.innerHTML =
          "<span class='tag'>" +
          u.city +
          "</span><h3>" +
          u.name +
          "</h3><p class='muted'>" +
          u.summary +
          "</p><p class='muted'>" +
          u.type +
          (u.founded ? " · تأسست " + u.founded : "") +
          "</p><div class='chip-row'>" +
          u.strengths
            .map(function (s) {
              return '<span class="chip">' + s + "</span>";
            })
            .join("") +
          "</div>" +
          (u.website
            ? "<p style='margin-top:12px'><a class='btn btn-ghost' href='" +
              u.website +
              "' target='_blank' rel='noopener'>الموقع الرسمي</a></p>"
            : "");
        uniGrid.appendChild(card);
      });
    }

    drawUnis();
  }
})();
