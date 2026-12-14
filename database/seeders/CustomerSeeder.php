<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        // Master data customer diambil dari data INITIAL_POS
        // Format: [code, name, phone]
        $customers = [
            ['CUS-004', 'FAJAR DINAMIKA SEJAHTERA', '-'],
            ['CUS-005', 'Adiwraksa atyanta', '-'],
            ['CUS-006', 'DUA PUTRA INTERINDO', '082114904293'],
            ['CUS-007', 'CV. Pranata Multipack Indonesia', '081218488504'],
            ['CUS-008', 'Jogja Deco', '-'],
            ['CUS-009', 'Skyline Jaya', '-'],
            ['CUS-010', 'Siklus Karya Global', '-'],
            ['CUS-011', 'Integra Indocabinet', '-'],
            ['CUS-012', 'Minami', '-'],
            ['CUS-013', 'Kota Jati', '-'],
            ['CUS-014', 'Kambium ( Erny )', '-'],
            ['CUS-015', 'Seijin', '-'],
            ['CUS-016', 'PT GREENWAY ENERGY INDONESIA', '-'],
            ['CUS-017', 'PT EASTWIND MANDIRI', '087731750654'],
            ['CUS-018', 'PT TRIMITRA BATERAI PRAKASA', '-'],
            ['CUS-019', 'PT SINERGI ANDALAN MADANI', '089523025836'],
            ['CUS-020', 'BAPAK BAYU SETIAWAN', '-'],
            ['CUS-021', 'PT ANTAMAS', '-'],
            ['CUS-022', 'PT GATRA MAPAN', '-'],
            ['CUS-023', 'PT ASTARI NIAGARA', '082299290124'],
            ['CUS-024', 'PT PALLISER INDONESIA', '08246594943'],
            ['CUS-025', 'PT LAPAN ECOGREEN GLOBALINDO', '081317480819'],
            ['CUS-026', 'PT TRIWALL NATURA SURABAYA', '-'],
            ['CUS-027', 'PT PROSPEK MANUNGGAL ERA INDUSTRI', '-'],
            ['CUS-028', 'PT. KARYA PUTRA SUKSES', '-'],
            ['CUS-029', 'PT. TRIMITRA MEBELINDO', '-'],
            ['CUS-030', 'SETIA KAWAN', '-'],
            ['CUS-031', 'PT TRIMITRA BATERAI', '-'],
            ['CUS-032', 'PT EVOLINE FURNITURE INDUSTRY', '-'],
            ['CUS-033', 'PT CIPTA PANEL BUANA', '-'],
            ['CUS-034', 'PT LAPAN ECOGREEN', '-'],
            ['CUS-035', 'PT RUMAH MASA DEPAN', '-'],
            ['CUS-036', 'PT SKYLINE JAYA', '-'],
            ['CUS-037', 'PT INTEGRA INDOCABINET', '-'],
            ['CUS-038', 'PT SIKLUS KARYA GLOBAL', '-'],
            ['CUS-039', 'BAPAK BAYU', '-'],
            ['CUS-040', 'SUGIHARA', '-'],
            ['CUS-041', 'RAYARD MICKE', '-'],
            ['CUS-042', 'PT GATRA', '-'],
            ['CUS-043', 'PT Tri Wall Natura', '-'],
            ['CUS-044', 'PT S2DIO INDUSTRIES', '-'],
            ['CUS-045', 'PT BONDVAST INDO SUKSES', '-'],
            ['CUS-046', 'PT PUTERA RACKINDO SEJAHTERA', '-'],
            ['CUS-047', 'PT ASAHIMAS FLAT GLASS TBK', '-'],
            ['CUS-048', 'PT RIMBA KENCANA BUMINUSA', '-'],
            ['CUS-049', 'PT DIMENSI USAHA MANDIRI', '08122784580'],
            ['CUS-050', 'PT SALT P&D', '082219424173'],
            ['CUS-051', 'PT CAPUNG KENCANA', '08176311908'],
            ['CUS-052', 'PT PLANK LIVING INDONESIA', '085729679278'],
            ['CUS-053', 'SUGIHARA GRAND AUTOMOTIVE', '081291100714'],
            ['CUS-054', 'PT RAYARD DELI INDONESIA', '089655882520'],
            ['CUS-055', 'PT TRICONVILLE INDONESIA', '081398972153'],
            ['CUS-056', 'CV INFINITE RATTAN CREATION', '08992783418'],
            ['CUS-057', 'Bpk Budi', '0811823362'],
            ['CUS-058', 'CV CATUR BHAKTI MANDIRI', '082133629926'],
            ['CUS-059', 'PT SINERGI ANDALAN MANDIRI', '089523025836'],
            ['CUS-060', 'PT. SEJIN LESTARI FURNITURE', '081213522271'],
            ['CUS-061', 'PT KOTA JATI FURINDO', '081325625928'],
            ['CUS-062', 'WADJA KARYA', '081916050999'],
            ['CUS-063', 'BAPAK IWAN', '081298339211'],
            ['CUS-064', 'PT KARYA CIPTA UNGGUL', '0817244372'],
            ['CUS-065', 'PT TALENTA ANUGERAH PRATAMA', '08215903493'],
            ['CUS-066', 'CV PRANATA MULTIPACK INDONESIA', '081218488504'],
            ['CUS-067', 'PT TEAK POLYMER COMPOSITES', '085776522171'],
            ['CUS-068', 'PT TRINCOVILLE INDONESIA', '08992783418'],
            ['CUS-069', 'PT JAYA ABADI PERKASA', '081325959455'],
            ['CUS-070', 'PAK IWAN', '081298339211'],
            ['CUS-071', 'PT ISAAC MANDIRI PAKINDO', '085894878921'],
            ['CUS-072', 'TAC COMPANY LIMITED (MATAK)', '085894878921'],
            ['CUS-073', 'PT SEJIN LESTARI FURNITURE', '-'],
            ['CUS-074', 'CV. BALI BAKTI ANGGARA', '-'],
            ['CUS-075', 'PT TRESNA KASIH INDONESIA', '-'],
            ['CUS-076', 'PT YOUNG INDONESIA PRATAMA', '082112555548'],
            ['CUS-077', 'CV MEGAH PRIMA INDO', '082299290124'],
            ['CUS-078', 'ASTARI NIAGARA', '082299290124'],
            ['CUS-079', 'PT EASTWIND INDONESIA', '087731750654'],
        ];

        foreach ($customers as [$code, $name, $phone]) {
            Customer::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'npwp' => null,
                    'payment_term_days' => 30,
                    'address' => null,
                    'shipping_address' => null,
                    'phone' => $phone === '-' ? null : $phone,
                    'email' => null,
                    'is_active' => true,
                ]
            );
        }
    }
}
