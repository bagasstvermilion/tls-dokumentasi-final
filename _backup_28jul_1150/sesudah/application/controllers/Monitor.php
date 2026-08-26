<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Monitor extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->library('session');
        $this->load->helper('url');

        if (!$this->session->userdata('username')) {
            $this->session->set_flashdata("msg", "<div class='alert bg-danger' role='alert'>
                <a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>
                <span style='color:white;'>Please login first.</span>
                </div>");
            redirect('login');
        }
    }

    public function index()
    {
        // View ini tidak menggunakan template base (header/sidebar) 
        // karena murni untuk Fullscreen TV Display di Pabrik.
        $this->load->view('monitor');
    }

    public function data()
    {
        // Pastikan hanya diakses via AJAX
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $hari_ini = shift_date();

        // Tarik data truk yang punya loading dock dan belum dicancel
        $this->db->select('loading_dock, no_antrean, no_polisi, status_loading, nama_sopir');
        $this->db->where('loading_dock IS NOT NULL');
        $this->db->where('status_loading !=', 'Cancel');
        $this->db->where('is_completed !=', 'yes'); // Truk yang sudah Completed tidak tampil di Monitor TV

        // Layar TV menampilkan keadaan FISIK dock saat ini. Selain seluruh truk
        // plan date yang sedang berjalan, ikut ditampilkan sisa truk plan date
        // sebelumnya yang MASIH loading — kalau tidak, layar mendadak kehilangan
        // truk yang fisiknya masih di dock tepat saat shift berganti jam 17:00.
        $plan_sebelumnya = date('Y-m-d', strtotime($hari_ini . ' -1 day'));

        $this->db->group_start();
        $this->db->where('tanggal', $hari_ini);
        $this->db->or_group_start();
        $this->db->where('tanggal', $plan_sebelumnya);
        $this->db->where('status_loading', 'Loading');
        $this->db->group_end();
        $this->db->group_end();
        // Urut berdasarkan antrean (urutan kedatangan), bukan nomor dock —
        // loading_dock nomornya bisa kembar (aktif vs riwayat) sehingga
        // urutannya tidak deterministik dan baris bertukar posisi tiap refresh.
        //
        // tanggal didahulukan karena no_antrean mulai lagi dari 1 tiap plan date:
        // tanpa ini, sisa truk plan date kemarin akan tersalip truk baru.
        $this->db->order_by('tanggal', 'ASC');
        $this->db->order_by('no_antrean', 'ASC');
        $trucks = $this->db->get('truck_logs')->result_array();

        $antrean = [];
        foreach ($trucks as $row) {
            $antrean[] = [
                'dock'       => $row['loading_dock'],
                'kedatangan' => $row['no_antrean'],
                'plat'       => $row['no_polisi'],
                'status'     => $row['status_loading'],
                'sopir'      => $row['nama_sopir']
            ];
        }

        // Return JSON ke layar TV
        header('Content-Type: application/json');
        echo json_encode($antrean);
        exit;
    }
}