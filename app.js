const API = "api.php?aksi=";
const ADMIN_WA = "6285708640888";

const $ = (s) => document.querySelector(s);

let products = [];
let adminData = null;
let activeCategory = "Semua";
let currentCustomer = null;
let customerStatusPromise = Promise.resolve();

let cart = JSON.parse(localStorage.getItem("ranggaCart") || "[]").map((x) => ({
  ...x,
  id: Number(x.id),
  jumlah: Math.max(1, Number(x.jumlah) || 1),
  harga: Number(x.harga) || 0,
  dipilih: x.dipilih !== false,
}));

// =========================================
// FORMAT DAN BANTUAN
// =========================================

const rupiah = (n) => "Rp" + Number(n || 0).toLocaleString("id-ID");

function safe(s) {
  return String(s ?? "").replace(
    /[&<>"']/g,
    (c) =>
      ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      })[c],
  );
}

function icon(k) {
  return /gas/i.test(k)
    ? "🔥"
    : /air/i.test(k)
      ? "💧"
      : /rumah/i.test(k)
        ? "🧼"
        : "🛒";
}

// =========================================
// KONEKSI API PHP
// =========================================

async function call(action, data) {
  const opt = data
    ? {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(data),
      }
    : {};

  const r = await fetch(API + action, opt);

  let j;

  try {
    j = await r.json();
  } catch {
    throw Error("Respons server bukan JSON. Periksa api.php.");
  }

  if (!r.ok || j.error) {
    throw Error(j.error || "Permintaan gagal.");
  }

  return j;
}

async function loadStoreInfo() {
  if (!$("#storeAddress")) return;

  try {
    const info = await call("info_toko");
    const alamat = $("#storeAddress");
    const jamOperasional = $("#storeHours");
    const nomor = $("#storePhone");
    const tautanWhatsapp = $("#storeWhatsapp");
    const alamatTop = $("#topStoreAddress");
    const jamTop = $("#topStoreHours");
    const nomorFooter = $("#footerStorePhone");
    const tautanWhatsappFooter = $("#footerStoreWhatsapp");

    if (alamat) alamat.textContent = info.alamat || "";
    if (jamOperasional) jamOperasional.textContent = info.jam_operasional || "";
    if (nomor) nomor.textContent = info.whatsapp || "";
    if (alamatTop) alamatTop.textContent = info.alamat || "";
    if (jamTop) jamTop.textContent = info.jam_operasional || "";
    if (nomorFooter) nomorFooter.textContent = info.whatsapp || "";

    let nomorUntukTautan = String(info.whatsapp || "").replace(/\D/g, "");
    if (nomorUntukTautan.startsWith("0")) {
      nomorUntukTautan = `62${nomorUntukTautan.slice(1)}`;
    }
    for (const tautan of [tautanWhatsapp, tautanWhatsappFooter]) {
      if (tautan && /^\d{8,20}$/.test(nomorUntukTautan)) {
        tautan.href = `https://wa.me/${nomorUntukTautan}`;
      } else if (tautan) {
        tautan.removeAttribute("href");
      }
    }
  } catch (e) {
    const pesanError = `Gagal memuat informasi toko: ${e.message}`;
    for (const selector of [
      "#storeAddress",
      "#storeHours",
      "#storePhone",
      "#topStoreAddress",
      "#topStoreHours",
      "#footerStorePhone",
    ]) {
      const element = $(selector);
      if (element) element.textContent = pesanError;
    }
    $("#storeWhatsapp")?.removeAttribute("href");
    $("#footerStoreWhatsapp")?.removeAttribute("href");
  }
}

window.addEventListener("storage", (event) => {
  if (event.key === "ranggaStoreInfoUpdated") {
    loadStoreInfo();
  }
});

// =========================================
// KERANJANG
// =========================================

function saveCart() {
  localStorage.setItem("ranggaCart", JSON.stringify(cart));

  const count = $("#cartCount");

  if (count) {
    count.textContent = cart.reduce((total, item) => total + item.jumlah, 0);
  }
}

function getSelectedCart() {
  return cart.filter((x) => x.dipilih);
}

function getCartTotal(items = getSelectedCart()) {
  return items.reduce(
    (total, x) => total + Number(x.harga) * Number(x.jumlah),
    0,
  );
}
// =========================================
// KATEGORI OTOMATIS DARI DATABASE
// =========================================

function renderCategories() {
  const area = $("#categoryList");
  if (!area) return;

  const categories = [
    "Semua",
    ...new Set(
      products
        .map((p) => String(p.kategori || "").trim())
        .filter((k) => k !== ""),
    ),
  ];

  area.innerHTML = categories
    .map(
      (kategori) => `
    <button
      type="button"
      class="category-item ${activeCategory === kategori ? "active" : ""}"
      data-category="${safe(kategori)}">
      <span>${kategori === "Semua" ? "🛒" : icon(kategori)}</span>
      <strong>${safe(kategori)}</strong>
    </button>
  `,
    )
    .join("");

  area.querySelectorAll(".category-item").forEach((button) => {
    button.addEventListener("click", () => {
      console.log("Kategori diklik:", button.dataset.category);

      activeCategory = button.dataset.category;
      renderCategories();
      renderProducts();
    });
  });
}
// =========================================
// SEMUA PRODUK
// =========================================

async function loadProducts() {
  const area = $("#productGrid");

  if (area) {
    area.innerHTML = "<p>Memuat produk...</p>";
  }

  try {
    const data = await call("produk");

    products = Array.isArray(data) ? data : [];
    console.log("DATA PRODUK:", products);
    console.log(
      "KATEGORI:",
      products.map((p) => p.kategori),
    );

    renderCategories();
    renderProducts();
  } catch (e) {
    if (area) {
      area.innerHTML = `
                <p class="error-message">
                    Gagal memuat produk: ${safe(e.message)}
                </p>
            `;
    }
  }
}
function renderProducts() {
  const area = $("#productGrid");

  if (!area) return;

  const term = ($("#search")?.value || "").trim().toLowerCase();

  // Filter berdasarkan kategori dan pencarian
  const list = products.filter((p) => {
    const cocokKategori =
      activeCategory === "Semua" ||
      String(p.kategori || "").toLowerCase() === activeCategory.toLowerCase();

    const cocokPencarian = `${p.nama || ""} ${p.kategori || ""}`
      .toLowerCase()
      .includes(term);

    return cocokKategori && cocokPencarian;
  });

  if ($("#productCount")) {
    $("#productCount").textContent = `${list.length} produk tersedia`;
  }

  if (!list.length) {
    area.innerHTML = "<p>Barang tidak ditemukan.</p>";
    return;
  }

  area.innerHTML = list
    .map(
      (p) => `
        <article class="product">

            ${
              p.gambar
                ? `<img
                    class="product-photo"
                    src="${safe(p.gambar)}"
                    alt="${safe(p.nama)}"
                    loading="lazy"
                    onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">

                    <div class="emoji" style="display:none;">
                        ${icon(p.kategori || "")}
                    </div>`
                : `<div class="emoji">
                    ${icon(p.kategori || "")}
                   </div>`
            }

            <div class="product-info">

                <small>${safe(p.kategori || "")}</small>

                <h3>${safe(p.nama)}</h3>

                <b class="price">${rupiah(p.harga)}</b>

                <small> / ${safe(p.satuan || "")}</small>

                <button
                    type="button"
                    class="btn primary full"
                    onclick="showDetail(${Number(p.id)})">
                    Lihat Detail
                </button>

            </div>
        </article>
    `,
    )
    .join("");
}
// =========================================
// DETAIL PRODUK
// =========================================

function showDetail(id) {
  const p = products.find((x) => Number(x.id) === Number(id));

  if (!p) return;

  let modal = $("#detailModal");

  if (!modal) {
    modal = document.createElement("div");
    modal.id = "detailModal";
    modal.className = "overlay product-detail-overlay";
    modal.addEventListener("click", (event) => {
      if (event.target === modal) closeDetail();
    });
    document.body.appendChild(modal);
  }

  modal.innerHTML = `
    <div class="modal product-detail-dialog">
      <button
        type="button"
        onclick="closeDetail()"
        class="x"
        aria-label="Tutup detail produk">
        ×
      </button>

      <div class="detail-layout">

        <div class="detail-image">
          ${
            p.gambar
              ? `<img
                   src="${safe(p.gambar)}"
                   alt="${safe(p.nama)}"
                   onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">

                 <div class="emoji" style="display:none;">
                   ${icon(p.kategori || "")}
                 </div>`
              : `<div class="emoji">
                   ${icon(p.kategori || "")}
                 </div>`
          }
        </div>

        <div class="detail-info">

          <small>${safe(p.kategori || "")}</small>

          <h2>${safe(p.nama)}</h2>

          <h3 class="price">
            ${rupiah(p.harga)} / ${safe(p.satuan || "")}
          </h3>

          <p>
            ${safe(p.deskripsi || "Belum ada deskripsi produk.")}
          </p>

          <label for="detailQty">Jumlah Barang</label>

          <input
            type="number"
            id="detailQty"
            min="1"
            max="999"
            value="1">

          <div class="product-detail-actions">
            <button type="button" class="btn light" onclick="closeDetail()">Tutup detail</button>
            <button type="button" class="btn primary" onclick="addCart(${Number(p.id)})">Masukkan Keranjang</button>
          </div>

        </div>

      </div>
    </div>
  `;

  modal.classList.add("show");
}

function closeDetail() {
  const modal = $("#detailModal");

  if (modal) {
    modal.classList.remove("show");
    modal.remove();
  }
}

// =========================================
// TAMBAH PRODUK KE KERANJANG
// =========================================

function addCart(id) {
  const p = products.find((x) => Number(x.id) === Number(id));

  if (!p) return;
  const jumlah = Math.floor(Number($("#detailQty")?.value || 1));

  if (!Number.isFinite(jumlah) || jumlah < 1 || jumlah > 999) {
    alert("Jumlah barang harus antara 1 sampai 999.");
    return;
  }

  const old = cart.find((x) => Number(x.id) === Number(id));

  if (old) {
    if (old.jumlah + jumlah > 999) {
      alert("Jumlah satu jenis barang maksimal 999.");
      return;
    }

    old.jumlah += jumlah;
    old.dipilih = true;
  } else {
    cart.push({
      id: Number(p.id),
      nama: p.nama,
      harga: Number(p.harga),
      satuan: p.satuan,
      jumlah,
      dipilih: true,
    });
  }

  saveCart();
  closeDetail();

  if (currentCustomer) {
    openOrderPopup();
  } else {
    showToast("Barang sudah masuk keranjang.");
  }
}

// =========================================
// POPUP CHECKOUT
// =========================================

async function openOrderPopup() {
  const modal = $("#waOrderModal");

  if (!modal) {
    alert("Popup checkout tidak ditemukan. Periksa ID waOrderModal di HTML.");
    return;
  }

  await customerStatusPromise;
  if (!currentCustomer) {
    bukaLogin(true);
    return;
  }

  // Server memakai alamat dari profil, jadi profil harus lengkap dulu
  if (!currentCustomer.no_hp || !currentCustomer.alamat) {
    showCustomerDashboard();
    showToast("Lengkapi nomor WhatsApp dan alamat di profil dulu, ya.", "error");
    return;
  }

  const selected = getSelectedCart();

  if (!selected.length) {
    alert("Pilih minimal satu barang terlebih dahulu.");
    return;
  }

  const itemsArea = $("#checkoutItems");
  const summaryArea = $("#checkoutSummary");

  if (itemsArea) {
    itemsArea.innerHTML = selected
      .map(
        (x) => `
          <div class="checkout-item">
            <div>
              <b>${safe(x.nama)}</b>
              <br>
              <small>
                ${rupiah(x.harga)} × ${x.jumlah} ${safe(x.satuan || "")}
              </small>
            </div>

            <b>${rupiah(x.harga * x.jumlah)}</b>
          </div>
        `,
      )
      .join("");
  }

  if (summaryArea) {
    summaryArea.textContent = rupiah(getCartTotal(selected));
  }

  const form = $("#orderForm");

  if (form) {
    $("#checkoutProfileNote")?.classList.toggle("hidden", !currentCustomer);

    if (currentCustomer) {
      for (const key of ["nama", "no_hp", "alamat"]) {
        if (form.elements[key]) {
          form.elements[key].value = currentCustomer[key] || "";
        }
      }
    }

    for (const key of ["nama", "no_hp", "alamat"]) {
      if (form.elements[key]) form.elements[key].readOnly = false;
    }

    const button = form.querySelector('[type="submit"]');

    if (button) {
      button.disabled = false;
      button.textContent = "Pesan melalui WhatsApp";
    }
  }

  modal.classList.remove("hidden");
  modal.classList.add("show");
}

function closeOrderPopup() {
  const modal = $("#waOrderModal");

  if (!modal) return;

  modal.classList.remove("show");
  modal.style.removeProperty("display");
}

// =========================================
// CHECKOUT DAN WHATSAPP
// =========================================

async function kirimPesananWhatsApp(e) {
  e.preventDefault();

  const selected = getSelectedCart();

  if (!selected.length) {
    alert("Keranjang masih kosong atau belum ada barang yang dipilih.");
    return;
  }

  const form = new FormData(e.target);

  const nama = String(form.get("nama") || "").trim();
  const noHp = String(form.get("no_hp") || "").trim();
  const alamat = String(form.get("alamat") || "").trim();
  const catatan = String(form.get("catatan") || "").trim();

  if (!nama || !noHp || !alamat) {
    alert("Nama, nomor WhatsApp, dan alamat wajib diisi.");
    return;
  }

  const button = e.submitter || e.target.querySelector('[type="submit"]');

  const teksTombol = button?.textContent || "";

  if (button) {
    button.disabled = true;
    button.textContent = "Menyimpan pesanan...";
  }

  const waTab = window.open("about:blank", "_blank");

  try {
    const r = await call("pesan", {
      nama,
      no_hp: noHp,
      alamat,
      catatan,
      items: selected.map((x) => ({
        id: Number(x.id),
        jumlah: Number(x.jumlah),
      })),
    });

    const lines = selected
      .map(
        (x, i) =>
          `${i + 1}. ${x.nama} (${x.jumlah} ${x.satuan || ""})\n` +
          `   ${rupiah(x.harga)} x ${x.jumlah} = ${rupiah(x.harga * x.jumlah)}`,
      )
      .join("\n");

    const total = getCartTotal(selected);

    const message = [
      "Halo Admin RANGGA MART, saya ingin memesan barang:",
      "",
      `Kode pesanan: ${r.kode}`,
      `Nama: ${nama}`,
      `WhatsApp: ${noHp}`,
      `Alamat: ${alamat}`,
      "",
      "Daftar pesanan:",
      lines,
      "",
      `TOTAL: ${rupiah(total)}`,
      catatan ? `Catatan: ${catatan}` : "",
      "",
      "Mohon konfirmasi pesanan saya. Terima kasih.",
    ]
      .filter(Boolean)
      .join("\n");

    const waUrl = `https://wa.me/${ADMIN_WA}?text=${encodeURIComponent(message)}`;

    const orderedIds = new Set(selected.map((x) => Number(x.id)));

    cart = cart.filter((x) => !orderedIds.has(Number(x.id)));

    saveCart();
    closeOrderPopup();

    if (waTab) {
      waTab.location.href = waUrl;
    } else {
      window.location.href = waUrl;
    }

    e.target.reset();

    alert(`Pesanan ${r.kode} berhasil disimpan. WhatsApp admin akan dibuka.`);

    if ($("#cartPage")) {
      renderCart();
    }
  } catch (err) {
    if (waTab) {
      waTab.close();
    }

    alert(err.message);

    if (button) {
      button.disabled = false;
      button.textContent = teksTombol || "Pesan melalui WhatsApp";
    }
  }
}

// =========================================
// HALAMAN KERANJANG
// =========================================

function showCart() {
  const page = $("#cartPage");

  if (!page) return;

  renderCart();
  $("#storeMain")?.classList.add("hidden");
  $("#mainFooter")?.classList.add("hidden");
  $("#customerDashboard")?.classList.remove("show");
  $("#productDetailPage")?.classList.add("hidden");
  page.classList.remove("hidden");
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function renderCart() {
  const area = $("#cartItems");

  if (!area) return;

  if (!cart.length) {
    area.innerHTML = "<p>Keranjang masih kosong.</p>";

    if ($("#cartSummary")) {
      $("#cartSummary").textContent = rupiah(0);
    }

    saveCart();
    return;
  }

  const semuaDipilih = cart.every((x) => x.dipilih);

  area.innerHTML = `
    <div class="cart-select-all">
      <label>
        <input
          type="checkbox"
          ${semuaDipilih ? "checked" : ""}
          onchange="selectAllCart(this.checked)">

        Pilih Semua Barang
      </label>
      <button type="button" id="deleteSelected">Hapus pilihan</button>
    </div>

    ${cart
      .map(
        (x) => `
        <div class="cart-row">

          <div class="cart-item-info">
            <label>
              <input
                type="checkbox"
                ${x.dipilih ? "checked" : ""}
                onchange="selectCartItem(${Number(x.id)}, this.checked)">

              <b>${safe(x.nama)}</b>
            </label>

            <small>
              ${rupiah(x.harga)} / ${safe(x.satuan || "")}
            </small>

            <small>
              Subtotal: ${rupiah(x.harga * x.jumlah)}
            </small>
          </div>

          <div class="qty">
            <button
              type="button"
              onclick="changeQty(${Number(x.id)}, -1)">
              −
            </button>

            <span>${x.jumlah}</span>

            <button
              type="button"
              onclick="changeQty(${Number(x.id)}, 1)">
              +
            </button>

            <button
              type="button"
              class="remove"
              onclick="removeCart(${Number(x.id)})">
              ×
            </button>
          </div>

        </div>
      `,
      )
      .join("")}
  `;

  if ($("#cartSummary")) {
    $("#cartSummary").textContent = rupiah(getCartTotal());
  }

  if ($("#deleteSelected")) {
    $("#deleteSelected").onclick = deleteSelectedCart;
  }

  saveCart();
}

function deleteSelectedCart() {
  const selectedCount = cart.filter((item) => item.dipilih).length;

  if (!selectedCount) {
    showToast("Pilih barang yang ingin dihapus terlebih dahulu.", "error");
    return;
  }

  if (!confirm(`Hapus ${selectedCount} barang terpilih dari keranjang?`)) {
    return;
  }

  cart = cart.filter((item) => !item.dipilih);
  renderCart();
}

function selectCartItem(id, checked) {
  const item = cart.find((x) => Number(x.id) === Number(id));

  if (item) {
    item.dipilih = checked;
  }

  renderCart();
}

function selectAllCart(checked) {
  cart.forEach((x) => {
    x.dipilih = checked;
  });

  renderCart();
}

function changeQty(id, n) {
  const item = cart.find((x) => Number(x.id) === Number(id));

  if (!item) return;

  const jumlahBaru = item.jumlah + n;

  if (jumlahBaru > 999) {
    alert("Jumlah maksimal 999.");
    return;
  }

  if (jumlahBaru <= 0) {
    cart = cart.filter((x) => Number(x.id) !== Number(id));
  } else {
    item.jumlah = jumlahBaru;
  }

  renderCart();
}

function removeCart(id) {
  cart = cart.filter((x) => Number(x.id) !== Number(id));

  renderCart();
}

async function goCheckout() {
  await openOrderPopup();
}

// =========================================
// EVENT KATALOG DAN KERANJANG
// =========================================

if ($("#cartOpen")) {
  $("#cartOpen").onclick = showCart;
}

if ($("#continueShopping")) {
  $("#continueShopping").onclick = showStorefront;
}

if ($("#checkoutOpen")) {
  $("#checkoutOpen").onclick = goCheckout;
}

if ($("#search")) {
  $("#search").addEventListener("input", renderProducts);
}

if ($("#orderForm")) {
  $("#orderForm").onsubmit = kirimPesananWhatsApp;
}

// Tombol tutup popup
document.querySelectorAll("[data-close]").forEach((b) => {
  b.onclick = () => {
    const target = $("#" + b.dataset.close);

    if (!target) return;
    if (
      document.body.classList.contains("auth-required") &&
      ["accountModal", "registerModal"].includes(target.id)
    ) {
      return;
    }

    target.classList.remove("show");
    target.style.removeProperty("display");
    if (target.id === "customerDashboard") setSidebarActive("home");
  };
});

document.querySelectorAll(".overlay").forEach((overlay) => {
  overlay.addEventListener("click", (event) => {
    if (event.target === overlay) {
      if (
        document.body.classList.contains("auth-required") &&
        ["accountModal", "registerModal"].includes(overlay.id)
      ) {
        return;
      }

      overlay.classList.remove("show");
      overlay.style.removeProperty("display");
      if (overlay.id === "customerDashboard") setSidebarActive("home");
    }
  });
});

document.addEventListener("keydown", (event) => {
  if (event.key !== "Escape") return;
  if (document.body.classList.contains("auth-required")) return;

  if ($("#detailModal")) {
    closeDetail();
    return;
  }

  const openOverlays = document.querySelectorAll(".overlay.show");
  const topOverlay = openOverlays[openOverlays.length - 1];
  topOverlay?.classList.remove("show");
  topOverlay?.style.removeProperty("display");
  if (topOverlay?.id === "customerDashboard") setSidebarActive("home");
});

// =========================================
// LOGIN DAN REGISTRASI PELANGGAN
// =========================================

if ($("#registerOpen")) {
  $("#registerOpen").onclick = () => {
    $("#accountModal")?.classList.remove("show");
    $("#registerModal")?.classList.add("show");
    $("#registerForm input[name='username']")?.focus();
  };
}

if ($("#loginOpen")) {
  $("#loginOpen").onclick = () => {
    $("#registerModal")?.classList.remove("show");
    $("#accountModal")?.classList.add("show");
    $("#loginForm input[name='username']")?.focus();
  };
}

function setCustomerProfile(customer) {
  currentCustomer = {
    nama: customer.nama || customer.username || "",
    username: customer.username || "",
    no_hp: customer.no_hp || "",
    alamat: customer.alamat || "",
  };

  if ($("#storeSidebarName")) {
    $("#storeSidebarName").textContent = currentCustomer.nama || "Pelanggan";
  }
  if ($("#storeSidebarUsername")) {
    $("#storeSidebarUsername").textContent = currentCustomer.username;
  }
  for (const [selector, value] of [
    ["#profileSummaryName", currentCustomer.nama],
    ["#profileSummaryUsername", currentCustomer.username],
    ["#profileSummaryPhone", currentCustomer.no_hp],
    ["#profileSummaryAddress", currentCustomer.alamat],
  ]) {
    const element = $(selector);
    if (element) element.textContent = value || "Lengkapi profil";
  }

  const profileForm = $("#customerProfileForm");
  if (profileForm) {
    for (const key of ["nama", "username", "no_hp", "alamat"]) {
      if (profileForm.elements[key]) {
        profileForm.elements[key].value = currentCustomer[key];
      }
    }
  }

}

function setAuthGate(belumLogin) {
  // Sidebar selalu tampil; isinya menyesuaikan status login
  document.body.classList.add("customer-nav-visible");
  $("#storeSidebar")?.classList.remove("hidden");
  $("#storeSidebar")?.removeAttribute("inert");
  $("#storeSidebar")?.setAttribute("aria-hidden", "false");

  $("#sidebarLogin")?.classList.toggle("hidden", !belumLogin);
  $("#sidebarProfile")?.classList.toggle("hidden", belumLogin);
  $(".store-sidebar-account")?.classList.toggle("hidden", belumLogin);
  $("#customerLogout")?.classList.toggle("hidden", belumLogin);

  // Tamu selalu melihat sidebar terbuka agar tombol Masuk terlihat
  const collapsed =
    !belumLogin && localStorage.getItem("ranggaSidebarCollapsed") === "1";
  document.body.classList.toggle("customer-sidebar-collapsed", collapsed);

  if (!belumLogin) {
    $("#accountModal")?.classList.remove("show");
    $("#registerModal")?.classList.remove("show");
  }
}

function bukaLogin(dariCheckout) {
  const keterangan = $("#accountModalSubtitle");
  if (keterangan) {
    keterangan.textContent =
      dariCheckout === true
        ? "Satu langkah lagi! Masuk atau daftar dulu, ya, supaya pesananmu bisa kami antar. Keranjangmu tetap tersimpan."
        : "Masuk untuk melihat profil dan memesan barang.";
  }
  $("#registerModal")?.classList.remove("show");
  $("#accountModal")?.classList.add("show");
  $("#loginForm input[name='username']")?.focus();
}

$("#sidebarLogin")?.addEventListener("click", bukaLogin);


function setSidebarActive(page) {
  $("#sidebarHome")?.classList.toggle("active", page === "home");
  $("#sidebarProfile")?.classList.toggle("active", page === "profile");
}

function showCustomerDashboard() {
  if (!currentCustomer) {
    bukaLogin();
    return;
  }

  setSidebarActive("profile");
  $("#customerDashboard")?.classList.add("show");
}

function showStorefront() {
  $("#customerDashboard")?.classList.remove("show");
  $("#storeMain")?.classList.remove("hidden");
  $("#mainFooter")?.classList.remove("hidden");
  $("#cartPage")?.classList.add("hidden");
  $("#productDetailPage")?.classList.add("hidden");
  setSidebarActive("home");
  window.scrollTo({ top: 0, behavior: "smooth" });
}

$("#sidebarHome")?.addEventListener("click", showStorefront);
$("#sidebarProfile")?.addEventListener("click", showCustomerDashboard);
$("#profileReturn")?.addEventListener("click", showStorefront);

$("#sidebarToggle")?.addEventListener("click", () => {
  const collapsed = document.body.classList.toggle("customer-sidebar-collapsed");
  localStorage.setItem("ranggaSidebarCollapsed", collapsed ? "1" : "0");
  $("#sidebarToggle")?.setAttribute("aria-expanded", String(!collapsed));
  $("#sidebarToggle")?.setAttribute(
    "aria-label",
    collapsed ? "Buka menu" : "Ciutkan menu",
  );
  $("#sidebarToggle .sidebar-label")?.replaceChildren(
    document.createTextNode(collapsed ? "Buka menu" : "Sembunyikan menu"),
  );
});

if ($("#loginForm")) {
  $("#loginForm").onsubmit = async (e) => {
    e.preventDefault();

    const f = new FormData(e.target);

    try {
      const r = await call("pelanggan_login", {
        username: f.get("username"),
        password: f.get("password"),
      });

      setCustomerProfile(r);
      setAuthGate(false);
      e.target.reset();
      $("#accountModal")?.classList.remove("show");
      showStorefront();
    } catch (err) {
      showToast(err.message, "error");
    }
  };
}

if ($("#registerForm")) {
  $("#registerForm").onsubmit = async (e) => {
    e.preventDefault();

    const f = new FormData(e.target);

    try {
      await call("pelanggan_daftar", {
        username: f.get("username"),
        password: f.get("password"),
      });

      const profile = await call("pelanggan_status");
      if (!profile.login) {
        throw Error("Akun berhasil dibuat, tetapi sesi belum aktif. Silakan login.");
      }
      setCustomerProfile(profile);
      setAuthGate(false);
      e.target.reset();
      $("#registerModal")?.classList.remove("show");
      showStorefront();
    } catch (err) {
      showToast(err.message, "error");
    }
  };
}

async function cekStatusPelanggan() {
  if (!$("#accountModal")) return;

  try {
    const r = await call("pelanggan_status");

    if (r.login) {
      setCustomerProfile(r);
      setAuthGate(false);
      showStorefront();
    } else {
      currentCustomer = null;
      setAuthGate(true);
    }
  } catch (err) {
    currentCustomer = null;
    setAuthGate(true);
    console.error("Gagal memeriksa sesi pelanggan:", err);
  }
}

if ($("#customerProfileForm")) {
  $("#customerProfileForm").onsubmit = async (e) => {
    e.preventDefault();
    const form = new FormData(e.target);

    try {
      const customer = await call("pelanggan_profil_simpan", {
        nama: form.get("nama"),
        no_hp: form.get("no_hp"),
        alamat: form.get("alamat"),
      });
      setCustomerProfile(customer);
      if ($("#profileSaveMessage")) {
        $("#profileSaveMessage").textContent = "Profil berhasil disimpan.";
      }
      showToast("Profil berhasil disimpan.");
    } catch (err) {
      if ($("#profileSaveMessage")) {
        $("#profileSaveMessage").textContent = err.message;
      }
      showToast(err.message, "error");
    }
  };
}

if ($("#customerLogout")) {
  $("#customerLogout").onclick = async () => {
    try {
      await call("pelanggan_logout", {});
      currentCustomer = null;
      showStorefront();
      setAuthGate(true);
      showToast("Anda telah keluar dari akun.");
    } catch (err) {
      showToast(err.message, "error");
    }
  };
}

function showToast(message, type = "success") {
  const toast = $("#toast");
  if (!toast) return;

  toast.textContent = message;
  toast.className = `toast show ${type}`;
  window.setTimeout(() => {
    toast.className = "toast hidden";
  }, 3500);
}

// =========================================
// LOGIN ADMIN
// =========================================

document.addEventListener("keydown", (event) => {
  if (event.ctrlKey && event.shiftKey && event.key.toLowerCase() === "p") {
    event.preventDefault();
    $("#adminModal")?.classList.add("show");
  }
});

if ($("#adminForm")) {
  $("#adminForm").onsubmit = async (e) => {
    e.preventDefault();

    const f = new FormData(e.target);

    try {
      await call("admin_login", {
        username: f.get("username"),
        password: f.get("password"),
      });

      window.location.href = "api.php";
    } catch (err) {
      alert(err.message);
    }
  };
}

// Logout admin
if ($("#adminLogout")) {
  $("#adminLogout").onclick = async () => {
    try {
      await call("admin_logout", {});

      window.location.href = "index.html";
    } catch (e) {
      alert(e.message);
    }
  };
}

// =========================================
// DASHBOARD ADMIN
// =========================================

async function loadAdmin() {
  try {
    const periode = $("#salesPeriod")?.value || "harian";
    adminData = await call(`admin_data&periode=${encodeURIComponent(periode)}`);

    renderAdmin();
  } catch (e) {
    alert(e.message);
  }
}

function renderAdmin() {
  if (!adminData) return;

  const ps = adminData.produk || [];
  const orders = adminData.pesanan || [];
  const infoToko = adminData.info_toko || {};

  const storeInfoForm = $("#storeInfoForm");
  if (storeInfoForm) {
    for (const field of ["alamat", "jam_operasional", "whatsapp"]) {
      if (storeInfoForm.elements[field]) {
        storeInfoForm.elements[field].value = infoToko[field] || "";
      }
    }
  }

  // Tabel produk admin
  if ($("#adminProducts")) {
    $("#adminProducts").innerHTML = ps.length
      ? `
        <table>
          <thead>
            <tr>
              <th>Foto / Barang</th>
              <th>Harga</th>
              <th>Aksi</th>
            </tr>
          </thead>

          <tbody>
            ${ps
              .map(
                (p) => `
                <tr>
                  <td data-label="Produk">
                    ${
                      p.gambar
                        ? `<img
                             class="admin-thumb"
                             src="${safe(p.gambar)}"
                             alt="">`
                        : `<span class="no-photo">Belum ada foto</span>`
                    }

                    <br>
                    <b>${safe(p.nama)}</b>
                    <br>

                    <small>
                      ${safe(p.kategori || "")} · ${safe(p.satuan || "")}
                    </small>
                  </td>

                  <td data-label="Harga">${rupiah(p.harga)}</td>

                  <td data-label="Aksi">
                    <button
                      type="button"
                      class="btn light"
                      onclick="editProduct(${Number(p.id)})">
                      Edit
                    </button>

                    <button
                      type="button"
                      class="btn danger"
                      onclick="deleteProduct(${Number(p.id)})">
                      Hapus
                    </button>
                  </td>
                </tr>
              `,
              )
              .join("")}
          </tbody>
        </table>
      `
      : "Belum ada barang.";
  }

  // Tabel pesanan admin
  if ($("#adminOrders")) {
    $("#adminOrders").innerHTML = orders.length
      ? `
        <table>
          <thead>
            <tr>
              <th>Pesanan</th>
              <th>Barang</th>
              <th>Total</th>
              <th>Status</th>
            </tr>
          </thead>

          <tbody>
            ${orders
              .map(
                (o) => `
                <tr>
                  <td data-label="Pesanan">
                    <b>${safe(o.kode)}</b>
                    <br>
                    ${safe(o.nama_pelanggan)}
                    <br>

                    <small>
                      ${safe(o.no_hp)}
                      <br>
                      ${safe(o.alamat)}
                    </small>
                  </td>

                  <td data-label="Barang">
                    ${(o.items || [])
                      .map(
                        (i) => `${safe(i.nama_produk)} × ${Number(i.jumlah)}`,
                      )
                      .join("<br>")}
                  </td>

                  <td data-label="Total">${rupiah(o.total)}</td>

                  <td data-label="Status">
                    <select
                      class="status-select"
                      onchange="changeStatus(${Number(o.id)}, this.value)">

                      ${["Baru", "Diproses", "Diantar", "Selesai", "Dibatalkan"]
                        .map(
                          (s) => `
                          <option
                            value="${s}"
                            ${o.status === s ? "selected" : ""}>
                            ${s}
                          </option>
                        `,
                        )
                        .join("")}

                    </select>
                  </td>
                </tr>
              `,
              )
              .join("")}
          </tbody>
        </table>
      `
      : "Belum ada pesanan.";
  }

  // Statistik sederhana
  const stats = adminData.statistik || {};

  if ($("#adminStats")) {
    $("#adminStats").innerHTML = [
      ["📦", "Jumlah Produk", stats.jumlah_produk || 0],
      ["🧾", "Jumlah Pesanan", stats.jumlah_pesanan || 0],
      ["💰", "Omzet", rupiah(stats.omzet || 0)],
      ["🛍️", "Barang Terjual", stats.barang_terjual || 0],
    ]
      .map(
        ([ikon, judul, nilai]) => `
          <div class="stat-card">
            <span>${ikon}</span>
            <small>${judul}</small>
            <h3>${nilai}</h3>
          </div>
        `,
      )
      .join("");
  }

  renderSalesChart(
    stats.penjualan_periode || [],
    stats.periode_grafik || "harian",
  );
}

function renderSalesChart(days, period) {
  const chart = $("#salesChart");
  if (!chart) return;

  const isMonthly = period === "bulanan";
  if ($("#salesChartTitle")) {
    $("#salesChartTitle").textContent = isMonthly
      ? "Penjualan 12 Bulan Terakhir"
      : "Penjualan 7 Hari Terakhir";
  }
  chart.setAttribute(
    "aria-label",
    isMonthly
      ? "Grafik penjualan dua belas bulan terakhir"
      : "Grafik penjualan tujuh hari terakhir",
  );

  if (!days.length) {
    chart.innerHTML = '<p class="chart-empty">Belum ada data penjualan.</p>';
    return;
  }

  const maxTotal = Math.max(...days.map((day) => Number(day.total) || 0), 1);
  chart.innerHTML = `
    <div class="sales-chart-scroll ${isMonthly ? "monthly" : ""}">
      <div class="sales-chart-bars ${isMonthly ? "monthly" : ""}">
        ${days
          .map((day) => {
            const date = new Date(`${day.periode}${isMonthly ? "-01" : ""}T00:00:00`);
            const label = new Intl.DateTimeFormat(
              "id-ID",
              isMonthly
                ? { month: "short", year: "2-digit" }
                : { weekday: "short", day: "numeric" },
            ).format(date);
            const value = Number(day.total) || 0;
            const height = value > 0 ? Math.max(8, (value / maxTotal) * 100) : 3;

            return `
              <div class="sales-chart-day" title="${safe(day.periode)}: ${rupiah(value)} · ${Number(day.jumlah_pesanan) || 0} pesanan selesai">
                <strong class="sales-chart-value">${value ? rupiah(value) : "—"}</strong>
                <div class="sales-chart-track">
                  <span class="sales-chart-bar" style="height:${height}%"></span>
                </div>
                <small>${safe(label)}</small>
              </div>
            `;
          })
          .join("")}
      </div>
    </div>
    <div class="sales-chart-legend"><span></span> Omzet pesanan selesai</div>
  `;

  if (isMonthly) {
    const scrollArea = chart.querySelector(".sales-chart-scroll.monthly");
    if (scrollArea) scrollArea.scrollLeft = scrollArea.scrollWidth;
  }
}

// =========================================
// PRODUK ADMIN
// =========================================

function tampilPreview(src) {
  const img = $("#imagePreview");

  if (!img) return;

  img.src = src || "";
  img.classList.toggle("hidden", !src);
}

function editProduct(id) {
  const p = adminData?.produk?.find((x) => Number(x.id) === Number(id));

  if (!p) return;

  const f = $("#productForm");

  if (!f) return;

  for (const k of ["id", "nama", "kategori", "harga", "satuan", "deskripsi"]) {
    if (f.elements[k]) {
      f.elements[k].value = p[k] ?? "";
    }
  }
  if (f.elements.gambar_url) {
    f.elements.gambar_url.value = /^https?:\/\//i.test(p.gambar || "")
      ? p.gambar
      : "";
  }

  if ($("#productImage")) {
    $("#productImage").value = "";
  }

  if ($("#formTitle")) {
    $("#formTitle").textContent = "Ubah Barang";
  }

  tampilPreview(p.gambar || "");
  $("#productModal")?.classList.add("show");
}

// Tombol tambah produk
if ($("#addProductOpen")) {
  $("#addProductOpen").onclick = () => {
    $("#productReset")?.click();
    const f = $("#productForm");
    if (f?.elements.id) f.elements.id.value = "";
    if ($("#formTitle")) $("#formTitle").textContent = "Tambah Produk";
    tampilPreview("");
    $("#productModal")?.classList.add("show");
  };
}

// Reset formulir produk
if ($("#productReset")) {
  $("#productReset").onclick = () => {
    const f = $("#productForm");

    if (!f) return;

    f.reset();

    if (f.elements.id) {
      f.elements.id.value = "";
    }

    if ($("#formTitle")) {
      $("#formTitle").textContent = "Tambah Produk";
    }

    tampilPreview("");
    $("#productModal")?.classList.remove("show");
  };
}

// Preview foto
if ($("#productImage")) {
  $("#productImage").addEventListener("change", function () {
    const file = this.files[0];

    if (!file) {
      tampilPreview("");
      return;
    }

    if (file.size > 3 * 1024 * 1024) {
      alert("Ukuran foto maksimal 3 MB.");
      this.value = "";
      tampilPreview("");
      return;
    }

    const reader = new FileReader();

    reader.onload = function (e) {
      tampilPreview(e.target.result);
    };

    reader.readAsDataURL(file);
  });
}

// Simpan produk
if ($("#productForm")) {
  $("#productForm").onsubmit = async (e) => {
    e.preventDefault();

    const f = e.target;
    const formData = new FormData(f);

    try {
      const r = await fetch(API + "produk_simpan", {
        method: "POST",
        body: formData,
      });

      let j;

      try {
        j = await r.json();
      } catch {
        throw Error("Respons server tidak valid.");
      }

      if (!r.ok || j.error) {
        throw Error(j.error || "Gagal menyimpan produk.");
      }

      f.reset();

      if (f.elements.id) {
        f.elements.id.value = "";
      }

      if ($("#formTitle")) {
        $("#formTitle").textContent = "Tambah Produk";
      }

      tampilPreview("");
      $("#productModal")?.classList.remove("show");

      await loadAdmin();
      await loadProducts();

      showToast("Data barang berhasil disimpan.");
    } catch (err) {
      alert(err.message);
    }
  };
}

if ($("#storeInfoForm")) {
  $("#storeInfoForm").onsubmit = async (event) => {
    event.preventDefault();

    const form = event.currentTarget;
    const message = $("#storeInfoMessage");
    if (message) message.textContent = "";

    try {
      const values = Object.fromEntries(new FormData(form));
      await call("info_toko_simpan", values);
      localStorage.setItem("ranggaStoreInfoUpdated", JSON.stringify(values));
      await loadAdmin();
      if (message) message.textContent = "Informasi toko berhasil disimpan.";
      showToast("Informasi toko berhasil disimpan.");
    } catch (error) {
      alert(error.message);
    }
  };
}

// =========================================
// HAPUS PRODUK
// =========================================

async function deleteProduct(id) {
  if (!confirm("Yakin ingin menonaktifkan barang ini dari katalog?")) {
    return;
  }

  try {
    await call("produk_hapus", { id });

    await loadAdmin();
    await loadProducts();
  } catch (e) {
    alert(e.message);
  }
}

// =========================================
// STATUS PESANAN
// =========================================

async function changeStatus(id, status) {
  try {
    await call("pesanan_status", {
      id,
      status,
    });

    await loadAdmin();
  } catch (e) {
    alert(e.message);
    await loadAdmin();
  }
}

// =========================================
// INISIALISASI
// =========================================

if ($("#year")) {
  $("#year").textContent = new Date().getFullYear();
}

saveCart();

// Memuat seluruh produk dari database ke katalog #products
loadProducts();
loadStoreInfo();

if ($("#accountModal")) {
  setAuthGate(true);
}
customerStatusPromise = cekStatusPelanggan();

// Memuat dashboard hanya jika sedang berada di halaman admin
if ($("#adminPanel")) {
  $("#salesPeriod")?.addEventListener("change", loadAdmin);

  document.querySelectorAll("[data-admin-page]").forEach((button) => {
    button.addEventListener("click", () => {
      const page = button.dataset.adminPage;

      document.querySelectorAll(".admin-nav[data-admin-page]").forEach((nav) => {
        nav.classList.toggle("active", nav.dataset.adminPage === page);
      });

      document.querySelectorAll(".admin-page").forEach((section) => {
        section.classList.toggle("hidden", section.id !== page);
      });

      if (page === "produk") {
        $("#produk")?.scrollIntoView({ behavior: "smooth" });
      }
    });
  });

  loadAdmin();
}