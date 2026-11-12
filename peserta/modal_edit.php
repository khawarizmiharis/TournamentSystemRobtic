<?php

/**
 * ==========================================================
 * MODAL EDIT PESERTA
 * File: peserta/modal_edit.php
 * ==========================================================
 *
 * Modal ini mendukung:
 * - Halaman Semua Peserta
 * - Halaman per kategori
 * - 12 kategori lomba
 *
 * Data peserta dimasukkan melalui JavaScript
 * dari tombol Edit.
 */

require_once __DIR__ . '/../helpers/report_helper.php';

$daftarKategori = getKategoriOptions();

?>


<!-- ======================================================
     MODAL EDIT PESERTA
====================================================== -->

<div
    class="modal fade"
    id="modalEdit"
    tabindex="-1"
    aria-labelledby="modalEditLabel"
    aria-hidden="true"
>

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content bg-dark text-light border-secondary">


            <!-- ==================================================
                 FORM EDIT
            =================================================== -->

            <form
                action="update.php"
                method="POST"
                id="formEditPeserta"
                autocomplete="off"
            >


                <!-- ==================================================
                     HEADER
                =================================================== -->

                <div class="modal-header border-secondary">

                    <h5
                        class="modal-title fw-bold"
                        id="modalEditLabel"
                    >

                        <i class="fas fa-user-edit me-2"></i>

                        Edit Peserta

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
                         ID PESERTA
                    =================================================== -->

                    <input
                        type="hidden"
                        name="id"
                        id="edit_id"
                    >


                    <!-- ==================================================
                         KATEGORI ASAL
                    =================================================== -->

                    <input
                        type="hidden"
                        name="kategori_asal"
                        id="edit_kategori_asal"
                    >


                    <!-- ==================================================
                         KATEGORI
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="edit_kategori"
                            class="form-label fw-bold"
                        >

                            Kategori Lomba

                            <span class="text-danger">
                                *
                            </span>

                        </label>


                        <select
                            name="kategori_slug"
                            id="edit_kategori"
                            class="form-select"
                            required
                        >

                            <option value="">

                                -- Pilih Kategori --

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

                            Kategori dapat diubah jika peserta
                            dipindahkan ke kategori lomba lain.

                        </div>

                    </div>


                    <!-- ==================================================
                         NAMA PESERTA
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="edit_nama"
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
                            id="edit_nama"
                            class="form-control"
                            maxlength="255"
                            placeholder="Masukkan nama peserta"
                            required
                        >

                    </div>


                    <!-- ==================================================
                         SEKOLAH
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="edit_sekolah"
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
                            id="edit_sekolah"
                            class="form-control"
                            maxlength="255"
                            placeholder="Masukkan sekolah / instansi"
                            required
                        >

                    </div>


                    <!-- ==================================================
                         SESI
                    =================================================== -->

                    <div class="mb-3">

                        <label
                            for="edit_sesi"
                            class="form-label fw-bold"
                        >

                            Sesi Pertandingan

                        </label>


                        <input
                            type="text"
                            name="sesi_pertandingan"
                            id="edit_sesi"
                            class="form-control"
                            maxlength="100"
                            placeholder="Contoh: Sesi 1 / A / Pagi"
                        >

                    </div>


                    <!-- ==================================================
                         INFORMASI
                    =================================================== -->

                    <div class="alert alert-info mb-0">

                        <i class="fas fa-circle-info me-1"></i>

                        Jika kategori diubah, peserta akan dipindahkan
                        dari kategori lama ke kategori yang baru.

                    </div>


                </div>


                <!-- ==================================================
                     FOOTER
                =================================================== -->

                <div class="modal-footer border-secondary">


                    <!-- BATAL -->

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal"
                    >

                        <i class="fas fa-times me-1"></i>

                      

                    </button>


                    <!-- SIMPAN -->

                    <button
                        type="submit"
                        class="btn btn-warning fw-bold"
                        id="btnUpdatePeserta"
                    >

                        <i class="fas fa-save me-1"></i>

                        

                    </button>


                </div>


            </form>


        </div>

    </div>

</div>


<!-- ======================================================
     JAVASCRIPT EDIT PESERTA
====================================================== -->

<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {


        /*
        |--------------------------------------------------------------------------
        | MODAL
        |--------------------------------------------------------------------------
        */

        const modalEdit =
            document.getElementById(
                'modalEdit'
            );


        /*
        |--------------------------------------------------------------------------
        | FORM
        |--------------------------------------------------------------------------
        */

        const formEdit =
            document.getElementById(
                'formEditPeserta'
            );


        /*
        |--------------------------------------------------------------------------
        | INPUT
        |--------------------------------------------------------------------------
        */

        const editId =
            document.getElementById(
                'edit_id'
            );


        const editKategori =
            document.getElementById(
                'edit_kategori'
            );


        const editKategoriAsal =
            document.getElementById(
                'edit_kategori_asal'
            );


        const editNama =
            document.getElementById(
                'edit_nama'
            );


        const editSekolah =
            document.getElementById(
                'edit_sekolah'
            );


        const editSesi =
            document.getElementById(
                'edit_sesi'
            );


        const btnUpdate =
            document.getElementById(
                'btnUpdatePeserta'
            );


        /*
        |--------------------------------------------------------------------------
        | SAAT MODAL DIBUKA
        |--------------------------------------------------------------------------
        |
        | Data diambil dari tombol:
        |
        | data-id
        | data-kategori
        | data-nama
        | data-sekolah
        | data-sesi
        |
        */

        if (modalEdit) {

            modalEdit.addEventListener(

                'show.bs.modal',

                function (event) {


                    /*
                    |--------------------------------------------------------------------------
                    | TOMBOL YANG DIKLIK
                    |--------------------------------------------------------------------------
                    */

                    const button =
                        event.relatedTarget;


                    if (!button) {

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | AMBIL DATA
                    |--------------------------------------------------------------------------
                    */

                    const id =
                        button.getAttribute(
                            'data-id'
                        ) || '';


                    const kategori =
                        button.getAttribute(
                            'data-kategori'
                        ) || '';


                    const nama =
                        button.getAttribute(
                            'data-nama'
                        ) || '';


                    const sekolah =
                        button.getAttribute(
                            'data-sekolah'
                        ) || '';


                    const sesi =
                        button.getAttribute(
                            'data-sesi'
                        ) || '';


                    /*
                    |--------------------------------------------------------------------------
                    | MASUKKAN KE FORM
                    |--------------------------------------------------------------------------
                    */

                    editId.value =
                        id;


                    editKategori.value =
                        kategori;


                    editKategoriAsal.value =
                        kategori;


                    editNama.value =
                        nama;


                    editSekolah.value =
                        sekolah;


                    editSesi.value =
                        sesi;

                }

            );

        }


        /*
        |--------------------------------------------------------------------------
        | VALIDASI SUBMIT
        |--------------------------------------------------------------------------
        */

        if (formEdit) {

            formEdit.addEventListener(

                'submit',

                function (event) {


                    /*
                    |--------------------------------------------------------------------------
                    | ID
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !editId.value.trim()
                    ) {

                        event.preventDefault();

                        alert(
                            'ID peserta tidak ditemukan.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | KATEGORI
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !editKategori.value.trim()
                    ) {

                        event.preventDefault();

                        editKategori.focus();

                        alert(
                            'Silakan pilih kategori.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | NAMA
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !editNama.value.trim()
                    ) {

                        event.preventDefault();

                        editNama.focus();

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
                        !editSekolah.value.trim()
                    ) {

                        event.preventDefault();

                        editSekolah.focus();

                        alert(
                            'Sekolah / instansi wajib diisi.'
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | DISABLE BUTTON
                    |--------------------------------------------------------------------------
                    */

                    btnUpdate.disabled =
                        true;


                    btnUpdate.innerHTML =

                        '<span ' +

                        'class="spinner-border ' +

                        'spinner-border-sm me-2">' +

                        '</span>' +

                        'Menyimpan...';

                }

            );

        }


        /*
        |--------------------------------------------------------------------------
        | MODAL DITUTUP
        |--------------------------------------------------------------------------
        */

        if (modalEdit) {

            modalEdit.addEventListener(

                'hidden.bs.modal',

                function () {


                    /*
                    |--------------------------------------------------------------------------
                    | BUTTON NORMAL
                    |--------------------------------------------------------------------------
                    */

                    btnUpdate.disabled =
                        false;


                    btnUpdate.innerHTML =

                        '<i class="fas fa-save me-1"></i>' +

                        ' Simpan Perubahan';

                }

            );

        }


    }
);

</script>