<?php

/**
 * ==========================================================
 * MODAL TAMBAH PESERTA
 * File: peserta/modal_tambah.php
 * ==========================================================
 */


/*
|--------------------------------------------------------------------------
| LOAD REPORT HELPER
|--------------------------------------------------------------------------
|
| Gunakan require_once supaya aman meskipun index.php
| sudah memanggil file ini sebelumnya.
|
*/

require_once __DIR__ . '/../helpers/report_helper.php';


/*
|--------------------------------------------------------------------------
| KATEGORI AKTIF
|--------------------------------------------------------------------------
|
| Digunakan agar ketika sedang membuka:
|
| index.php?kategori=sumo-basic
|
| maka Sumo Basic otomatis terpilih.
|
*/

$kategoriAktif = isset($_GET['kategori'])
    ? trim($_GET['kategori'])
    : '';


/*
|--------------------------------------------------------------------------
| DAFTAR KATEGORI
|--------------------------------------------------------------------------
*/

$daftarKategori = getKategoriOptions();

?>


<!-- ======================================================
     MODAL TAMBAH PESERTA
====================================================== -->

<div
    class="modal fade"
    id="modalTambah"
    tabindex="-1"
    aria-labelledby="modalTambahLabel"
    aria-hidden="true"
>

    <div
        class="modal-dialog
               modal-lg
               modal-dialog-centered"
    >

        <div
            class="modal-content
                   bg-dark
                   text-light
                   border-secondary"
        >


            <!-- ======================================================
                 FORM TAMBAH PESERTA
            ======================================================= -->

            <form
                id="formTambahPeserta"
                action="save.php"
                method="POST"
                autocomplete="off"
            >


                <!-- ==================================================
                     HEADER
                =================================================== -->

                <div
                    class="modal-header
                           border-secondary"
                >

                    <h5
                        class="modal-title fw-bold"
                        id="modalTambahLabel"
                    >

                        <i class="fas fa-user-plus me-2"></i>

                        Tambah Peserta

                    </h5>


                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal"
                        aria-label="Tutup"
                    ></button>

                </div>


                <!-- ==================================================
                     BODY
                =================================================== -->

                <div class="modal-body">


                    <!-- ==================================================
                         KATEGORI
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="kategoriSlugTambah"
                            class="form-label fw-bold"
                        >

                            Kategori Lomba

                            <span class="text-danger">
                                *
                            </span>

                        </label>


                        <select
                            name="kategori_slug"
                            id="kategoriSlugTambah"
                            class="form-select"
                            required
                        >

                            <option value="">

                                -- Pilih Kategori Lomba --

                            </option>


                            <?php foreach (
                                $daftarKategori as
                                $slug => $namaKategori
                            ): ?>


                                <option

                                    value="<?= htmlspecialchars(
                                        $slug,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"

                                    <?= (
                                        $kategoriAktif === $slug
                                    )
                                        ? 'selected'
                                        : ''
                                    ?>

                                >

                                    <?= htmlspecialchars(
                                        $namaKategori,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                </option>


                            <?php endforeach; ?>


                        </select>


                        <div class="form-text text-secondary">

                            Pilih kategori lomba tempat peserta
                            akan didaftarkan.

                        </div>

                    </div>


                    <!-- ==================================================
                         NAMA PESERTA
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="namaPesertaTambah"
                            class="form-label fw-bold"
                        >

                            Nama Peserta

                            <span class="text-danger">
                                *
                            </span>

                        </label>


                        <input
                            type="text"
                            name="nama_peserta"
                            id="namaPesertaTambah"
                            class="form-control"
                            placeholder="Masukkan nama peserta / nama tim"
                            maxlength="255"
                            required
                        >


                        <div class="form-text text-secondary">

                            Masukkan nama peserta atau nama tim
                            sesuai data pendaftaran.

                        </div>

                    </div>


                    <!-- ==================================================
                         SEKOLAH
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="sekolahTambah"
                            class="form-label fw-bold"
                        >

                            Sekolah / Instansi

                            <span class="text-danger">
                                *
                            </span>

                        </label>


                        <input
                            type="text"
                            name="sekolah"
                            id="sekolahTambah"
                            class="form-control"
                            placeholder="Masukkan nama sekolah / instansi"
                            maxlength="255"
                            required
                        >

                    </div>


                    <!-- ==================================================
                         SESI PERTANDINGAN
                    =================================================== -->

                    <div class="mb-3">

    <label
        for="sesiPertandinganTambah"
        class="form-label fw-bold"
    >
        Sesi Pertandingan
    </label>

    <select
        name="sesi_pertandingan"
        id="sesiPertandinganTambah"
        class="form-select"
    >

        <option value="">
            -- Otomatis (Dibagi &amp; Dijadwalkan Sistem) --
        </option>

        <?php for ($i = 1; $i <= 20; $i++): ?>

            <option value="Sesi <?= $i ?>">
                Sesi <?= $i ?> (Manual)
            </option>

        <?php endfor; ?>

    </select>

    <div class="form-text text-secondary">
        Biarkan pada pilihan <strong>Otomatis</strong> agar sistem langsung membagi sesi
        dan menentukan jadwal waktu perlombaan sesuai kategori yang dipilih.
    </div>

</div>


                    <!-- ==================================================
                         INFORMASI
                    =================================================== -->

                    <div
                        class="alert
                               alert-info
                               mb-0"
                    >

                        <div class="d-flex gap-2">

                            <div>

                                <i class="fas fa-circle-info"></i>

                            </div>


                            <div>

                                <strong>
                                    Informasi
                                </strong>

                                <br>

                                Peserta akan otomatis disimpan ke
                                tabel database sesuai kategori lomba
                                yang dipilih.

                            </div>

                        </div>

                    </div>


                </div>


                <!-- ==================================================
                     FOOTER
                =================================================== -->

                <div
                    class="modal-footer
                           border-secondary"
                >


                    <!-- BATAL -->

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal"
                    >

                        <i class="fas fa-times me-1"></i>

                       

                    </button>


                    <!-- RESET -->

                    <button
                        type="reset"
                        class="btn btn-outline-info"
                    >

                        <i class="fas fa-rotate-left me-1"></i>

                        

                    </button>


                    <!-- SIMPAN -->

                    <button
                        type="submit"
                        class="btn btn-warning fw-bold"
                        id="btnSimpanPeserta"
                    >

                        <i class="fas fa-save me-1"></i>

                        

                    </button>


                </div>


            </form>

        </div>

    </div>

</div>


<!-- ======================================================
     SCRIPT MODAL TAMBAH
====================================================== -->

<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {

        /*
        |--------------------------------------------------------------------------
        | ELEMENT
        |--------------------------------------------------------------------------
        */

        const modalTambah =
            document.getElementById(
                'modalTambah'
            );

        const formTambah =
            document.getElementById(
                'formTambahPeserta'
            );

        const btnSimpan =
            document.getElementById(
                'btnSimpanPeserta'
            );

        const kategori =
            document.getElementById(
                'kategoriSlugTambah'
            );

        const nama =
            document.getElementById(
                'namaPesertaTambah'
            );

        const sekolah =
            document.getElementById(
                'sekolahTambah'
            );


        /*
        |--------------------------------------------------------------------------
        | VALIDASI FORM
        |--------------------------------------------------------------------------
        */

        if (formTambah) {

            formTambah.addEventListener(
                'submit',
                function (event) {

                    /*
                    |--------------------------------------------------------------------------
                    | KATEGORI
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !kategori.value.trim()
                    ) {

                        event.preventDefault();

                        kategori.focus();

                        alert(
                            'Silakan pilih kategori lomba.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | NAMA
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !nama.value.trim()
                    ) {

                        event.preventDefault();

                        nama.focus();

                        alert(
                            'Nama peserta wajib diisi.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | SEKOLAH
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !sekolah.value.trim()
                    ) {

                        event.preventDefault();

                        sekolah.focus();

                        alert(
                            'Sekolah / instansi wajib diisi.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | DISABLE BUTTON
                    |--------------------------------------------------------------------------
                    |
                    | Mencegah double submit.
                    |
                    */

                    if (btnSimpan) {

                        btnSimpan.disabled =
                            true;

                        btnSimpan.innerHTML =

                            '<span ' +

                            'class="spinner-border ' +

                            'spinner-border-sm me-2" ' +

                            'role="status">' +

                            '</span>' +

                            'Menyimpan...';

                    }

                }
            );

        }


        /*
        |--------------------------------------------------------------------------
        | MODAL DITUTUP
        |--------------------------------------------------------------------------
        */

        if (modalTambah) {

            modalTambah.addEventListener(
                'hidden.bs.modal',
                function () {

                    /*
                    |--------------------------------------------------------------------------
                    | BUTTON NORMAL
                    |--------------------------------------------------------------------------
                    */

                    if (btnSimpan) {

                        btnSimpan.disabled =
                            false;

                        btnSimpan.innerHTML =

                            '<i class="fas fa-save me-1"></i>' +

                            ' Simpan Peserta';

                    }

                }
            );

        }

    }
);

</script>