function editData(btn) {
    console.log(btn.dataset); // Check what's inside
    document.getElementById("payee_id").value = btn.dataset.payeeId;
    document.getElementById("input1").value = btn.dataset.payeeName;
    document.getElementById("input2").value = btn.dataset.businessAddress;
    document.getElementById("input3").value = btn.dataset.foreignAddress;
    document.getElementById("input4").value = btn.dataset.zipCode;
    document.getElementById("input5").value = btn.dataset.typeOfRegistration;
    document.getElementById("input6").value = btn.dataset.proprietorship;
    document.getElementById("tinno").value = btn.dataset.tinNo;

}