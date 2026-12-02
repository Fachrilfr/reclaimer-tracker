// Kalender kolom tanggal ikut terbuka saat bagian mana pun dari kolomnya diklik, tidak
// hanya ikon kalender. Browser lama tanpa showPicker tetap memakai perilaku bawaannya.
export function openPicker(e) {
  try {
    e.currentTarget.showPicker?.();
  } catch {
    // showPicker menolak bila kolom nonaktif atau bukan dari klik pengguna
  }
}
