document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll("form").forEach(f => {
        f.addEventListener("submit", e => {
            let b = f.querySelector("button[type='submit']");
            if(b) { b.classList.add("processing"); b.innerText = "Processing..."; }
        });
    });
});
function joinWaitlist(id, count) {
    if(confirm(`⚠️ QUEUE ALERT: ${count} people ahead.\nYou will be AUTO-BOOKED & CHARGED if a seat opens.\nProceed?`)) {
        window.location.href = `waitlist_join.php?class_id=${id}`;
    }
}