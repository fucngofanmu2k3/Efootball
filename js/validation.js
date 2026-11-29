/* Keep browser form feedback in English, including browsers set to another language. */
(() => {
    'use strict';
    document.addEventListener('invalid', event => {
        const field = event.target;
        if (!field.validity || field.validity.customError) return;
        const state = field.validity;
        let message = 'Please check this field.';
        if (state.valueMissing) message = field.type === 'checkbox' ? 'Please select this checkbox to continue.' : 'Please complete this field.';
        else if (state.typeMismatch) message = field.type === 'email' ? 'Please enter a valid email address.' : 'Please enter a valid URL.';
        else if (state.patternMismatch) message = field.type === 'tel' ? 'Please enter a valid phone number in the requested format.' : 'Please use the requested format.';
        else if (state.tooShort) message = 'Please enter at least ' + field.minLength + ' characters.';
        else if (state.tooLong) message = 'Please enter no more than ' + field.maxLength + ' characters.';
        else if (state.rangeUnderflow) message = 'Please enter a value of at least ' + field.min + '.';
        else if (state.rangeOverflow) message = 'Please enter a value no greater than ' + field.max + '.';
        else if (state.stepMismatch) message = 'Please enter a valid value using increments of ' + (field.step || '1') + '.';
        else if (state.badInput) message = 'Please enter a valid number.';
        field.setCustomValidity(message);
        field.dataset.englishValidation = 'true';
    }, true);
    const clearFeedback = event => {
        const field = event.target;
        if (field.dataset?.englishValidation === 'true') {
            field.setCustomValidity('');
            delete field.dataset.englishValidation;
        }
    };
    document.addEventListener('input', clearFeedback, true);
    document.addEventListener('change', clearFeedback, true);
})();
