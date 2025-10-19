document.getElementById("guestForm").addEventListener("submit", function (e) {
  e.preventDefault();

  const formData = new FormData(this);

  fetch("add-guest.php", {
    method: "POST",
    body: formData
  })
  .then(response => response.text())
  .then(result => {
    document.getElementById("msg").innerHTML = result;
    document.getElementById("guestForm").reset();
  })
  .catch(error => {
    document.getElementById("msg").innerHTML = "<p style='color:red'>❌ Error: " + error + "</p>";
  });
});
