document.addEventListener("DOMContentLoaded", () => {
    const carSelect = document.getElementById("car_id");
    const pickupInput = document.getElementById("pickup_date");
    const returnInput = document.getElementById("expected_return_date");
    const previewBox = document.getElementById("price_preview");

    function updateEstimate() {
        if (!carSelect || !pickupInput || !returnInput || !previewBox) return;

        const selectedOption = carSelect.options[carSelect.selectedIndex];
        const rate = parseFloat(selectedOption?.dataset?.rate || "0");
        const startVal = pickupInput.value;
        const endVal = returnInput.value;

        if (rate > 0 && startVal && endVal) {
            const start = new Date(startVal + "T00:00:00");
            const end = new Date(endVal + "T00:00:00");

            if (end >= start) {
                const days = Math.floor((end - start) / (1000 * 60 * 60 * 24)) + 1;
                const total = (days * rate).toFixed(2);
                previewBox.textContent = `Estimated Duration: ${days} day(s) — Estimated Total: $${total}`;
                return;
            }
        }

        previewBox.textContent = "Select a car and valid dates to preview estimated cost.";
    }

    carSelect?.addEventListener("change", updateEstimate);
    pickupInput?.addEventListener("change", updateEstimate);
    returnInput?.addEventListener("change", updateEstimate);
});