<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token'];

    // wajib_ganti_password sengaja TIDAK di $fillable: hanya diubah lewat jalur khusus
    // (buat akun, reset password, ganti password), bukan dari isian form.
    // active_store_id (PBI-026) juga tidak di $fillable: hanya diubah lewat simpanTokoAktif().
    protected $casts = ['email_verified_at' => 'datetime', 'password' => 'hashed', 'wajib_ganti_password' => 'boolean',
                        'active_store_id' => 'integer'];

    /**
     * Empat jenis akun (PBI-104 / PBI-027) beserta nama tampilannya.
     *  - super_admin : akses penuh, semua toko.
     *  - manager     : hak seperti super admin, tapi hanya di toko yang di-assign.
     *  - admin_area  : input & kelola transaksi di toko yang di-assign.
     *  - supervisor  : hanya melihat toko yang di-assign, tidak bisa mengubah data.
     */
    public const ROLES = [
        'super_admin' => 'Super Admin',
        'manager'     => 'Manager',
        'admin_area'  => 'Admin Area',
        'supervisor'  => 'Supervisor',
    ];

    // Relasi ke toko (many-to-many)
    public function stores()
    {
        return $this->belongsToMany(Store::class, 'store_user')->withPivot('assigned_at');
    }

    // Helper role
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function isAdminArea(): bool
    {
        return $this->role === 'admin_area';
    }

    // Hanya-lihat: semua request selain GET ditolak (RestrictViewer), toko dibatasi assign.
    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor';
    }

    /**
     * Hak "atasan": super admin, atau manager (yang tokonya sudah dibatasi lewat
     * accessibleStores / CheckStoreAccess). Dipakai di tempat yang dulu khusus
     * super admin tapi kini juga milik manager — mis. lewati kunci bulan, Log Aktivitas.
     */
    public function isSuperAdminOrManager(): bool
    {
        return $this->isSuperAdmin() || $this->isManager();
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst(str_replace('_', ' ', (string) $this->role));
    }

    // Ambil toko yang bisa diakses user ini. Hanya super admin yang melihat semua toko;
    // manager, admin area, dan supervisor terbatas pada toko yang di-assign.
    public function accessibleStores()
    {
        if ($this->isSuperAdmin()) {
            return Store::where('is_active', true)->get();
        }
        return $this->stores()->where('is_active', true)->get();
    }

    public function accessibleStoreIds(): array
    {
        return $this->accessibleStores()->pluck('id')->toArray();
    }

    /**
     * Toko aktif pilihan user (PBI-026), disimpan di akun → teringat lintas halaman,
     * login ulang, dan perangkat. NULL = "Semua Toko".
     *
     * Kalau akses ke toko itu sudah dicabut (atau tokonya dinonaktifkan), pilihan
     * dikosongkan di sini juga — supaya tidak ada halaman yang memakai toko yang
     * sudah tidak boleh dibuka.
     */
    public function tokoAktif(): ?Store
    {
        $id = $this->tokoAktifId();
        return $id ? Store::find($id) : null;
    }

    public function tokoAktifId(): ?int
    {
        $id = $this->active_store_id ? (int) $this->active_store_id : null;
        if ($id === null) return null;

        if (!in_array($id, array_map('intval', $this->accessibleStoreIds()), true)) {
            $this->simpanTokoAktif(null);
            return null;
        }
        return $id;
    }

    /**
     * Simpan pilihan toko aktif. Toko di luar akses user ditolak (return false).
     * saveQuietly: berganti toko itu kegiatan sehari-hari, bukan perubahan data —
     * tidak perlu masuk Log Aktivitas (pelajaran HF-003: log membengkak).
     */
    public function simpanTokoAktif(?int $storeId): bool
    {
        if ($storeId !== null && !in_array($storeId, array_map('intval', $this->accessibleStoreIds()), true)) {
            return false;
        }
        if ($this->active_store_id != $storeId) {   // != longgar: "5" sama dengan 5, null beda dgn 5
            $this->forceFill(['active_store_id' => $storeId])->saveQuietly();
        }
        return true;
    }

    /** Cache per request: id toko yang di-assign (termasuk toko nonaktif). */
    private ?array $tokoDiAssign = null;

    /**
     * SATU-SATUNYA aturan akses data per toko (PBI-028). Dipakai CheckStoreAccess
     * (toko dari URL/form) dan Controller::wajibAksesToko (toko pemilik data yang
     * dibuka lewat nomor ID). Super admin bebas; jenis akun lain hanya toko yang
     * di-assign — termasuk toko yang sudah nonaktif, supaya riwayatnya tetap terbuka.
     */
    public function bisaAksesToko(?int $storeId): bool
    {
        if ($this->isSuperAdmin()) return true;
        if (!$storeId) return false;

        $this->tokoDiAssign ??= $this->stores()->pluck('stores.id')->map(fn ($id) => (int) $id)->all();
        return in_array($storeId, $this->tokoDiAssign, true);
    }
}
