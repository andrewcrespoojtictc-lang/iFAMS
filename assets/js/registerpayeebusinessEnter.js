const input1 = document.getElementById("input1");
const input2 = document.getElementById("input2");
const input3 = document.getElementById("input3");
const input4 = document.getElementById("input4");
const input5 = document.getElementById("input5");
const input6 = document.getElementById("input6");
const input7 = document.getElementById("tinno");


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

input3.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input4.focus(); // or submit the form
    }
});

input4.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input5.focus(); // or submit the form
    }
});

input5.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input6.focus(); // or submit the form
    }
});

input6.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        input7.focus(); // or submit the form
    }
});
