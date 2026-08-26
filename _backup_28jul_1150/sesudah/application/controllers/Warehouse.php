<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Warehouse extends CI_Controller
{
    // Jumlah loading dock fisik yang tersedia di gudang.
    const MAX_DOCK = 4;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->library('session');
        $this->load->helper('url');

        // Pengecekan Login
        if (!$this->session->userdata('username')) {
            $this->session->set_flashdata('msg', "<div class='alert bg-danger' role='alert'><span style='color:white;'>Please login first.</span></div>");
            redirect('login');
        }

        // Proteksi Role
        $role = strtolower(trim($this->session->userdata('role')));
        if (!in_array($role, ['warehouse', 'admin', 'whcs'])) {
            redirect('login/home');
        }
    }

    // ══════════════════════════════════════════════════════════
    // INDEX – render halaman (tanpa data tabel, data load via AJAX)
    // ══════════════════════════════════════════════════════════
    public function index()
    {
        $hari_ini  = shift_date();
        $view_date = $this->input->get('view_date') ? $this->input->get('view_date') : $hari_ini;

        // Dropdown history tanggal
        $this->db->select('tanggal');
        $this->db->distinct();
        $this->db->order_by('tanggal', 'DESC');
        $tgl_list     = $this->db->get('truck_logs')->result_array();
        $list_tanggal = array_column($tgl_list, 'tanggal');
        if (!in_array($hari_ini, $list_tanggal)) {
            array_unshift($list_tanggal, $hari_ini);
        }

        $data = [
            'hari_ini'     => $hari_ini,
            'view_date'    => $view_date,
            'list_tanggal' => $list_tanggal,
            'shift_range'  => shift_range_text($view_date),

            // Layout
            'header'  => "layout/header",
            'sidebar' => "layout/sidebar",
            'body'    => "body/warehouse/index"
        ];

        $this->load->view('template', $data);
    }

    // ══════════════════════════════════════════════════════════
    // GET_DATA – endpoint AJAX, return JSON untuk tabel
    // ══════════════════════════════════════════════════════════
    public function get_data($view_date = null)
    {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $view_date = $view_date ?? shift_date();

        // Ambil data truk
        $this->db->where('tanggal', $view_date);
        $this->db->order_by('no_antrean', 'DESC');
        $trucks_raw = $this->db->get('truck_logs')->result_array();

        // Ambil data dari CS History untuk cross-check jumlah box & berat
        $this->db->select('kedatangan_truck, qty_box_pallet_total, berat_isi_truck');
        $this->db->where('tanggal_jadwal', $view_date);
        $cs_data = $this->db->get('cs_history')->result_array();

        $trucks_final = [];
        foreach ($trucks_raw as $truck) {
            $no_antrean_str = (string) $truck['no_antrean'];
            $berat_material_cs = 0.0;
            $qty_box_cs = 0.0;

            // 1. Cari data di baris Induk (Summary) di CS
            foreach ($cs_data as $cs_row) {
                $kedatangan = trim((string) $cs_row['kedatangan_truck']);
                if ($kedatangan === $no_antrean_str) {
                    $berat_material_cs = floatval($cs_row['berat_isi_truck'] ?? 0);
                    $qty_box_cs = floatval($cs_row['qty_box_pallet_total'] ?? 0);

                    if ($berat_material_cs > 0 && $berat_material_cs < 100) {
                        $berat_material_cs *= 1000;
                    }
                    break;
                }
            }

            // 2. Jika baris induk 0 (Kosong), jumlahkan dari anak-anaknya (misal 1.1, 1.2)
            if ($qty_box_cs == 0) {
                foreach ($cs_data as $cs_row) {
                    $kedatangan = trim((string) $cs_row['kedatangan_truck']);
                    if (strpos($kedatangan, $no_antrean_str . '.') === 0) {
                        $qty_box_cs += floatval($cs_row['qty_box_pallet_total'] ?? 0);
                    }
                }
            }

            $truck['jumlah_box'] = ($qty_box_cs > 0) ? intval($qty_box_cs) : "-";
            $truck['berat_material'] = ($berat_material_cs > 0) ? intval(round($berat_material_cs)) : "-";

            // Pastikan jika status di DB null atau string kosong, dikirim sebagai null ke JS
            if (empty($truck['status_loading'])) {
                $truck['status_loading'] = null;
            }

            $trucks_final[] = $truck;
        }

        // AMBIL SEMUA LOG REMARK (Security & Warehouse) per trans_no yang tampil
        $trans_no_list = array_filter(array_column($trucks_final, 'trans_no'));
        $remark_map = [];
        if (!empty($trans_no_list)) {
            $this->db->where_in('trans_no', $trans_no_list);
            $this->db->order_by('created_at', 'DESC');
            $logs = $this->db->get('remark_logs')->result_array();
            foreach ($logs as $log) {
                $remark_map[$log['trans_no']][] = $log;
            }
        }
        foreach ($trucks_final as &$tf) {
            $tf['remark_logs'] = $remark_map[$tf['trans_no']] ?? [];
        }

        header('Content-Type: application/json');
        echo json_encode($trucks_final);
        exit;
    }

    // ══════════════════════════════════════════════════════════
    // PROSES_TABEL_WAREHOUSE – batch update / delete / single update
    // ══════════════════════════════════════════════════════════
    public function proses_tabel_warehouse()
    {
        $action = $this->input->post('action');

        try {
            if ($action && strpos($action, 'single_update_') === 0) {
                $parts = explode('_', $action);
                $truck_id = intval(end($parts));
                $err = $this->_update_truck_wh($truck_id);
                if ($err !== null) {
                    $this->session->set_flashdata('warning', $err);
                } else {
                    $this->session->set_flashdata('success', "Data Gudang berhasil diupdate & sinkron ke CS!");
                }
            } elseif ($action === 'batch_update') {
                $all_ids = $this->input->post('row_ids');
                if (!empty($all_ids)) {
                    $errors = [];
                    foreach ($all_ids as $truck_id) {
                        $err = $this->_update_truck_wh(intval($truck_id));
                        if ($err !== null) {
                            $errors[] = $err;
                        }
                    }
                    if (!empty($errors)) {
                        // Baris lain tetap tersimpan; yang ditolak dilaporkan satu per satu.
                        $this->session->set_flashdata('warning', "Sebagian baris tidak tersimpan — " . implode(' | ', $errors));
                    } else {
                        $this->session->set_flashdata('success', "Berhasil mengupdate data massal & sinkron ke CS!");
                    }
                }
            } elseif ($action === 'batch_delete') {
                $selected_ids = $this->input->post('selected_rows');
                if (!empty($selected_ids)) {
                    foreach ($selected_ids as $truck_id) {
                        $cek = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();
                        if ($cek && ($cek['is_completed'] ?? 'no') === 'yes') {
                            continue;
                        }
                        $this->db->where('id', $truck_id);
                        $this->db->update('truck_logs', [
                            'loading_dock' => NULL,
                            'status_loading' => NULL, // Diubah ke NULL agar benar-benar kosong
                            'remarks_wh' => NULL
                        ]);
                        $this->_push_to_cs($truck_id, NULL, '');
                    }
                    $this->session->set_flashdata('success', "Berhasil mengosongkan antrean gudang yang dicentang!");
                } else {
                    $this->session->set_flashdata('warning', "Tidak ada baris yang dicentang!");
                }
            }
        } catch (Exception $e) {
            $this->session->set_flashdata('danger', "Error Database: " . $e->getMessage());
        }

        redirect('warehouse');
    }

    // ══════════════════════════════════════════════════════════
    // PRIVATE – Alokasi Loading Dock Otomatis
    // Dock TIDAK pernah diisi manual. Slot dianggap terpakai hanya
    // selama truk berstatus 'Loading'; begitu Finish/Cancel/Waiting
    // angkanya tetap tersimpan sebagai riwayat tapi slotnya bebas.
    // ══════════════════════════════════════════════════════════
    private function _dock_terpakai($tanggal, $exclude_truck_id)
    {
        // Dock adalah benda FISIK — slot terpakai kalau ada truk yang sedang
        // Loading di situ, tak peduli dia milik plan date mana. Ini penting saat
        // shift berganti jam 17:00: truk plan date kemarin bisa saja masih loading
        // ketika truk plan date baru mulai check-in.
        //
        // Dibatasi satu plan date ke belakang, bukan dihapus sama sekali, supaya
        // baris lama yang terlanjur nyangkut di status Loading (lupa di-Finish)
        // tidak mengunci dock selamanya.
        $plan_sebelumnya = date('Y-m-d', strtotime($tanggal . ' -1 day'));

        $this->db->select('loading_dock');
        $this->db->where('tanggal >=', $plan_sebelumnya);
        $this->db->where('tanggal <=', $tanggal);
        $this->db->where('status_loading', 'Loading');
        $this->db->where('loading_dock IS NOT NULL');
        $this->db->where('id !=', $exclude_truck_id);
        $rows = $this->db->get('truck_logs')->result_array();

        return array_map('intval', array_column($rows, 'loading_dock'));
    }

    // ══════════════════════════════════════════════════════════
    // PRIVATE – Penjaga urutan antrean (FIFO)
    // Truk tidak boleh mulai Loading kalau masih ada truk yang datang
    // lebih dulu tapi belum dilayani sama sekali. no_antrean di-generate
    // Security saat check-in (MAX+1 per tanggal), jadi itulah urutan datang.
    //
    // Truk dianggap "sudah dilayani" bila statusnya Loading/Finish/Cancel
    // atau sudah completed. Truk yang sedang Loading TIDAK menghalangi —
    // kalau tidak, dock 2–4 tidak akan pernah terpakai.
    // Return no_antrean penghalang, atau null bila jalur bersih.
    // ══════════════════════════════════════════════════════════
    private function _antrean_penghalang($tanggal, $no_antrean)
    {
        $this->db->select('no_antrean');
        $this->db->where('tanggal', $tanggal);
        $this->db->where('no_antrean <', $no_antrean);
        $this->db->where("(is_completed IS NULL OR is_completed <> 'yes')", NULL, FALSE);
        $this->db->where("(status_loading IS NULL OR status_loading NOT IN ('Loading','Finish','Cancel'))", NULL, FALSE);
        $this->db->order_by('no_antrean', 'ASC');
        $this->db->limit(1);
        $row = $this->db->get('truck_logs')->row_array();

        return $row ? intval($row['no_antrean']) : null;
    }

    // Menentukan dock untuk sebuah truk berdasarkan status barunya.
    // Return ['dock' => int|null, 'error' => string|null]
    private function _resolve_dock($truck, $status_baru)
    {
        // Selain 'Loading' dock tidak diubah — angkanya dipertahankan sebagai
        // riwayat "tadi loading di dock berapa". Slotnya sendiri sudah bebas,
        // karena _dock_terpakai() hanya menghitung truk berstatus Loading.
        // Di tabel, dock riwayat ditandai garis putus-putus agar tidak
        // tertukar dengan dock yang sedang aktif dipakai.
        if ($status_baru !== 'Loading') {
            return ['dock' => $truck['loading_dock'], 'error' => null];
        }

        // Sudah Loading dan sudah pegang dock → jangan dipindah-pindah.
        // FIFO tidak dicek ulang di sini supaya menyimpan remark pada truk
        // yang sedang loading tidak ikut tertolak.
        if ($truck['status_loading'] === 'Loading' && !empty($truck['loading_dock'])) {
            return ['dock' => intval($truck['loading_dock']), 'error' => null];
        }

        // Truk baru boleh mulai Loading — pastikan tidak menyerobot antrean.
        $penghalang = $this->_antrean_penghalang($truck['tanggal'], $truck['no_antrean']);
        if ($penghalang !== null) {
            return [
                'dock'  => null,
                'error' => "Antrean $penghalang datang lebih dulu dan belum dilayani. Urutan loading dikunci sistem — layani antrean $penghalang terlebih dahulu."
            ];
        }

        $terpakai = $this->_dock_terpakai($truck['tanggal'], $truck['id']);

        // Kalau truk ini sebelumnya sempat di dock tertentu dan slot itu masih
        // bebas, pakai lagi dock yang sama supaya truk tidak "berpindah" dock
        // tanpa alasan saat statusnya dikembalikan ke Loading.
        $dock_lama = intval($truck['loading_dock'] ?? 0);
        if ($dock_lama >= 1 && $dock_lama <= self::MAX_DOCK && !in_array($dock_lama, $terpakai, true)) {
            return ['dock' => $dock_lama, 'error' => null];
        }

        // Selain itu ambil dock bebas terkecil (sekuensial 1..MAX_DOCK).
        for ($dock = 1; $dock <= self::MAX_DOCK; $dock++) {
            if (!in_array($dock, $terpakai, true)) {
                return ['dock' => $dock, 'error' => null];
            }
        }

        return [
            'dock'  => null,
            'error' => 'Semua ' . self::MAX_DOCK . ' loading dock sedang terpakai. Selesaikan salah satu truk yang sedang Loading terlebih dahulu.'
        ];
    }

    // ══════════════════════════════════════════════════════════
    // PRIVATE – update satu baris gudang (Manual/Massal Form Submit)
    // Return null jika sukses, atau string error jika ditolak.
    // ══════════════════════════════════════════════════════════
    private function _update_truck_wh($truck_id)
    {
        $cek = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();
        if (!$cek || ($cek['is_completed'] ?? 'no') === 'yes') {
            return null;
        }

        $status_loading = $this->input->post("status_loading_$truck_id");
        $remarks_wh = trim($this->input->post("remarks_$truck_id"));

        $status_final = (!empty($status_loading)) ? $status_loading : NULL;

        // Loading dock ditentukan sistem, bukan dari input user.
        $resolve = $this->_resolve_dock($cek, $status_final);
        if ($resolve['error'] !== null) {
            return "Antrean {$cek['no_antrean']}: " . $resolve['error'];
        }

        $this->db->where('id', $truck_id);
        $this->db->update('truck_logs', [
            'loading_dock'   => $resolve['dock'],
            'status_loading' => $status_final, // Jika kosong set NULL
            'remarks_wh'     => $remarks_wh
        ]);

        if (!empty($remarks_wh)) {
            $truck = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();
            if ($truck) {
                $this->db->insert('remark_logs', [
                    'trans_no'   => $truck['trans_no'],
                    'remarks'    => $remarks_wh,
                    'role'       => 'warehouse',
                    'created_by' => $this->session->userdata('username')
                ]);
            }
        }

        $this->_push_to_cs($truck_id, $status_final, $remarks_wh);

        return null;
    }

    // ══════════════════════════════════════════════════════════
    // PRIVATE – Sinkronisasi (Nembak) Status ke Tabel CS
    // ══════════════════════════════════════════════════════════
    private function _push_to_cs($truck_id, $status, $remarks)
    {
        $truck = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();
        if ($truck) {
            $antrean = (string) $truck['no_antrean'];
            $tgl = $truck['tanggal'];

            $this->db->where('tanggal_jadwal', $tgl);
            $this->db->group_start();
            $this->db->where('kedatangan_truck', $antrean);
            $this->db->or_like('kedatangan_truck', $antrean . '.', 'after');
            $this->db->group_end();

            $this->db->update('cs_history', [
                'status_tracking' => $status, // Menyimpan nilai asli (bisa berupa NULL jika kosong)
                'remark' => $remarks
            ]);
        }
    }

    // ══════════════════════════════════════════════════════════
    // AJAX_UPDATE_TRUCK_WH – Endpoint Baru untuk Auto-Save Real-time
    // ══════════════════════════════════════════════════════════
    public function ajax_update_truck_wh()
    {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $truck_id = intval($this->input->post('truck_id'));
        if (!$truck_id) {
            echo json_encode(['status' => 'error', 'message' => 'ID tidak valid']);
            exit;
        }

        $cek = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();
        if (!$cek) {
            echo json_encode(['status' => 'error', 'message' => 'Data truk tidak ditemukan']);
            exit;
        }
        if (($cek['is_completed'] ?? 'no') === 'yes') {
            echo json_encode(['status' => 'error', 'message' => 'Data sudah completed']);
            exit;
        }

        $status_loading = $this->input->post('status_loading');
        $remarks_wh     = trim($this->input->post('remarks') ?? '');

        // Persiapan Update — hanya sentuh kolom yang MEMANG dikirim di request.
        // Kalau field tidak dikirim, jangan ditimpa (mencegah status/remark ke-reset tak sengaja).
        // CATATAN: loading_dock sengaja TIDAK dibaca dari input — nilainya murni
        // ditentukan server lewat _resolve_dock() saat status berubah ke 'Loading'.
        $update_data = [];
        if ($this->input->post('status_loading') !== null) {
            // Jika status_loading kosong (""), simpan sebagai NULL di database
            $status_final = (!empty($status_loading)) ? $status_loading : NULL;

            $resolve = $this->_resolve_dock($cek, $status_final);
            if ($resolve['error'] !== null) {
                // Dock penuh → status BATAL berubah. Kirim nilai lama supaya UI bisa revert.
                header('Content-Type: application/json');
                echo json_encode([
                    'status'         => 'error',
                    'message'        => $resolve['error'],
                    'status_loading' => $cek['status_loading'],
                    'loading_dock'   => $cek['loading_dock']
                ]);
                exit;
            }

            $update_data['status_loading'] = $status_final;
            $update_data['loading_dock']   = $resolve['dock'];
        }
        if ($this->input->post('remarks') !== null) {
            $update_data['remarks_wh'] = $remarks_wh;
        }

        if (!empty($update_data)) {
            $this->db->where('id', $truck_id);
            $this->db->update('truck_logs', $update_data);
        }

        // Jika ada remark baru, masukkan ke log
        if ($this->input->post('remarks') !== null && !empty($remarks_wh)) {
            $this->db->insert('remark_logs', [
                'trans_no'   => $cek['trans_no'],
                'remarks'    => $remarks_wh,
                'role'       => 'warehouse',
                'created_by' => $this->session->userdata('username')
            ]);
        }

        // Ambil data terbaru pasca update untuk disinkronkan ke CS
        $truck_updated = $this->db->get_where('truck_logs', ['id' => $truck_id])->row_array();

        // Tetap kirimkan nilai asli status_loading (NULL atau String) ke sistem CS tanpa mematikan nilai NULL-nya
        $this->_push_to_cs($truck_id, $truck_updated['status_loading'], $truck_updated['remarks_wh'] ?? '');

        // Ambil history remark warehouse terbaru untuk dikembalikan ke client
        // DESC supaya catatan terbaru muncul paling atas — konsisten dengan get_data() saat refresh
        $this->db->where('trans_no', $cek['trans_no']);
        $this->db->where('role', 'warehouse');
        $this->db->order_by('created_at', 'DESC');
        $new_logs = $this->db->get('remark_logs')->result_array();

        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'message' => 'Data berhasil disimpan!',
            // Dikembalikan supaya kolom dock di tabel langsung terisi tanpa menunggu auto-refresh.
            'loading_dock'   => $truck_updated['loading_dock'],
            'status_loading' => $truck_updated['status_loading'],
            'new_remarks_html' => $this->_render_ajax_remarks($new_logs)
        ]);
        exit;
    }

    // Helper render log via PHP untuk dikembalikan ke AJAX
    private function _render_ajax_remarks($logs)
    {
        if (empty($logs)) return '<div class="log-empty">Belum ada catatan.</div>';
        $html = '';
        foreach ($logs as $l) {
            $waktu = substr($l['created_at'] ?? '', 0, 16);
            $html .= '<div class="log-line"><span class="log-meta role-warehouse">[' . htmlspecialchars($l['created_by'] ?? '') . ', ' . $waktu . ']</span> ' . htmlspecialchars($l['remarks'] ?? '') . '</div>';
        }
        return $html;
    }
}
