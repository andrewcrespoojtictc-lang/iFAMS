function numberToWords(num) {
    if (num == 0) return "Zero";

    const ones = [
        "", "One", "Two", "Three", "Four", "Five", "Six", "Seven",
        "Eight", "Nine", "Ten", "Eleven", "Twelve", "Thirteen",
        "Fourteen", "Fifteen", "Sixteen", "Seventeen", "Eighteen", "Nineteen"
    ];

    const tens = [
        "", "", "Twenty", "Thirty", "Forty", "Fifty",
        "Sixty", "Seventy", "Eighty", "Ninety"
    ];

    function convertHundreds(n) {
        let str = "";

        if (n >= 100) {
            str += ones[Math.floor(n / 100)] + " Hundred";
            n %= 100;
            if (n) str += " ";
        }

        if (n >= 20) {
            str += tens[Math.floor(n / 10)];
            n %= 10;
            if (n) str += " " + ones[n];
        } else if (n > 0) {
            str += ones[n];
        }

        return str;
    }

    let result = "";

    if (num >= 1000000000) {
        result += convertHundreds(Math.floor(num / 1000000000)) + " Billion ";
        num %= 1000000000;
    }

    if (num >= 1000000) {
        result += convertHundreds(Math.floor(num / 1000000)) + " Million ";
        num %= 1000000;
    }

    if (num >= 1000) {
        result += convertHundreds(Math.floor(num / 1000)) + " Thousand ";
        num %= 1000;
    }

    if (num > 0) {
        result += convertHundreds(num);
    }

    return result.trim();
}

function convertAmount() {
    let amount = parseFloat(document.getElementById("input8").value);

    if (isNaN(amount)) {
        document.getElementById("input17").value = "";
        return;
    }

    // Separate pesos and cents
    let pesos = Math.floor(amount);
    let cents = Math.round((amount - pesos) * 100);

    // Handle cases like 1.999 => 2.00
    if (cents === 100) {
        pesos++;
        cents = 0;
    }

    let result = "";

    // Pesos
    if (pesos > 0) {
        result += numberToWords(pesos) + " Peso";
        if (pesos !== 1) result += "s";
    } else {
        result += "Zero Pesos";
    }

    // Cents
    if (cents > 0) {
        result += " and " + numberToWords(cents) + " Cent";
        if (cents !== 1) result += "s";
    }

    result += " Only";

    document.getElementById("input17").value = result;
}