const inputs = [];

for (let i = 1; i <= 15; i++) {
    inputs.push(document.getElementById(`input${i}`));
}

inputs.forEach((input, index) => {
    input.addEventListener("keydown", function(event) {
        if (event.key === "Enter") {
            event.preventDefault();

            const nextInput = inputs[index + 1];

            if (nextInput) {
                nextInput.focus();
            } else {
                // After input15, go back to input1 or submit
                inputs[0].focus();
            }
        }
    });
});