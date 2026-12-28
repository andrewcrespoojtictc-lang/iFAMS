function newtransactioneditData(btn) {
    console.log(btn.dataset); // Check what's inside

    document.getElementById("advice_id").value = btn.dataset.adviceId;
    document.getElementById("input1").value = btn.dataset.bankId;
    updateBankAccountOptions(btn.dataset.bankaccountnumberId);
    document.getElementById("input2").value = btn.dataset.fundId;
    document.getElementById("input4").value = btn.dataset.checkNumber;
    document.getElementById("input5").value = btn.dataset.obrAccountcode;
    document.getElementById("input6").value = btn.dataset.payeeId;
    document.getElementById("input7").value = btn.dataset.particulars;
    document.getElementById("input8").value = btn.dataset.amount;

    convertAmount();

    document.getElementById("input9").value = btn.dataset.taxOne;
    document.getElementById("input10").value = btn.dataset.taxTwo;
    document.getElementById("input11").value = btn.dataset.taxThree;
    document.getElementById("input12").value = btn.dataset.taxFive;
    document.getElementById("input13").value = btn.dataset.taxTen;
    document.getElementById("input14").value = btn.dataset.voucherNo;
    document.getElementById("input15").value = btn.dataset.checkDate;

    // Automatic scroll pataas sa form
window.scrollTo({
    top: 0,
    behavior: "smooth"
});
}

