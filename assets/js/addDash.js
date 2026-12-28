function addDash() {
    const input = document.getElementById("tinno");

    let value = input.value.replace(/-/g, "");

    // Maximum 14 digits
    value = value.substring(0, 14);

    let formatted = "";

    if (value.length > 0) {
        formatted = value.substring(0, 3);
    }

    if (value.length > 3) {
        formatted += "-" + value.substring(3, 6);
    }

    if (value.length > 6) {
        formatted += "-" + value.substring(6, 9);
    }

    if (value.length > 9) {
        formatted += "-" + value.substring(9, 14);
    }

    input.value = formatted;
}
