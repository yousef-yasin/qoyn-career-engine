/*
 * Shared recruitment-status vocabulary (Integration Phase 2).
 *
 * Both company_results.php (the matched-student list) and
 * company_student_profile.php (the single-student detail page) need the
 * same status labels, the same allowed order, and the same status ->
 * color mapping for the status pill/select. Kept in one file so neither
 * page carries its own copy of this lookup — a status only has one real
 * label and one real color, platform-wide.
 *
 * Colors are hardcoded hex (not CSS custom properties) deliberately: this
 * file is shared by two pages whose stylesheets don't define an identical
 * token set (company_results.php defines --blue, portfolio.css/
 * company_student_profile.php does not), so the values here are simply the
 * same real hex values those pages already use for good/warn/bad/info,
 * kept in sync in one place instead of guessed independently per page.
 */
window.QoynRecruitmentStatus = (function () {
  const ORDER = ["saved", "shortlisted", "interview", "accepted", "rejected", "hired"];

  const LABEL_KEYS = {
    saved: "recruit_status_saved",
    shortlisted: "recruit_status_shortlisted",
    interview: "recruit_status_interview",
    accepted: "recruit_status_accepted",
    rejected: "recruit_status_rejected",
    hired: "recruit_status_hired"
  };

  const LABELS = {
    saved: "Saved",
    shortlisted: "Shortlisted",
    interview: "Interview",
    accepted: "Accepted",
    rejected: "Rejected",
    hired: "Hired"
  };

  const COLORS = {
    saved:       { bg: "#f1f4fa", color: "#0b2856" },
    shortlisted: { bg: "#eaf1ff", color: "#2578ff" },
    interview:   { bg: "#fff5e0", color: "#B26A00" },
    accepted:    { bg: "rgba(31,138,95,.10)", color: "#1F8A5F" },
    rejected:    { bg: "#FBE9E7", color: "#C0392B" },
    hired:       { bg: "#0A2E5D", color: "#ffffff" }
  };

  function tr(status) {
    const key = LABEL_KEYS[status];
    if (!key) return typeof t === "function" ? t("recruit_status_not_started") : "Not started";
    return typeof t === "function" ? t(key) : LABELS[status];
  }

  function label(status) {
    return tr(status);
  }

  function colorFor(status) {
    return COLORS[status] || { bg: "#f1f4fa", color: "#64748b" };
  }

  function pillHtml(status) {
    const c = colorFor(status);
    return '<span class="recruitment-pill" style="background:' + c.bg + ";color:" + c.color + '">' + label(status) + "</span>";
  }

  function selectHtml(studentId, currentStatus) {
    const options = ['<option value="">' + tr(null) + '</option>']
      .concat(ORDER.map((s) => '<option value="' + s + '"' + (s === currentStatus ? " selected" : "") + ">" + tr(s) + "</option>"));
    return '<select class="recruitment-select" data-student-id="' + studentId + '">' + options.join("") + "</select>";
  }

  return { ORDER, LABELS, label, colorFor, pillHtml, selectHtml };
})();
