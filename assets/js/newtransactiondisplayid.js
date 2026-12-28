
document.getElementById('input6').addEventListener('input', function () {
    const value = this.value;
    const options = document.querySelectorAll('#bankpayeeList option');
    const idField = document.getElementById('payee_id');

    idField.value = '';

    options.forEach(option => {
        if (option.value === value) {
            idField.value = option.dataset.id;
        }
    });
});

document.getElementById('input1').addEventListener('input', function () {
    const value = this.value;
    const options = document.querySelectorAll('#banknameList option');
    const idField = document.getElementById('bank_id');

    idField.value = '';

    options.forEach(option => {
        if (option.value === value) {
            idField.value = option.dataset.id;
        }
    });
});

document.getElementById('input2').addEventListener('input', function () {
    const value = this.value;
    const options = document.querySelectorAll('#bankfundList option');
    const idField = document.getElementById('fund_id');

    idField.value = '';

    options.forEach(option => {
        if (option.value === value) {
            idField.value = option.dataset.id;
        }
    });
});
document.getElementById('input3').addEventListener('input', function () {
    const value = this.value;
    const options = document.querySelectorAll('#bankaccountnumberList option');
    const idField = document.getElementById('bankaccountnumber_id');

    idField.value = '';

    options.forEach(option => {
        if (option.value === value) {
            idField.value = option.dataset.id;
        }
    });
});