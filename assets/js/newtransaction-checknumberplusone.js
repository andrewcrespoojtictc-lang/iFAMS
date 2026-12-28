function saveNumber() {
    // Kunin ang kasalukuyang check number
    let checknumber = Number(document.getElementById("input4").value);

    // Dito ilagay ang saving logic mo (database/localStorage/etc.)
    console.log("Saved number:", checknumber);

    // Pagkatapos ma-save, mag-plus one
    let nextNumber = checknumber + 1;

    // I-update ang input sa susunod na number
    document.getElementById("input4").value = nextNumber;

    // Display result
    document.getElementById("result").innerHTML =
        "Saved. Next check number: " + nextNumber;
}
