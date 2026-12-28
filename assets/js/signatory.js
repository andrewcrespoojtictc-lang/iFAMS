const input1 = document.getElementById("input1");
const input2 = document.getElementById("input2");
const input3 = document.getElementById("input3");


input1.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input2.focus();
    }
});

input2.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input3.focus();
    }
});

input3.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input1.focus(); // or submit the form
    }
});
