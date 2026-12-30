
"use strict";

document.addEventListener("DOMContentLoaded", function () {

    console.log("EthioHire loaded successfully!");

    const searchForm = document.getElementById("jobSearchForm");

    if (searchForm) {
        searchForm.addEventListener("submit", function () {

            const button = document.getElementById("searchBtn");

            if (button) {
                button.disabled = true;
                button.textContent = "Searching...";
            }

        });
    }

});
