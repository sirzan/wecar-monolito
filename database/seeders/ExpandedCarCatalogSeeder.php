<?php

namespace Database\Seeders;

use App\Models\CarBrand;
use App\Models\CarModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ExpandedCarCatalogSeeder extends Seeder
{
    /**
     * Additional brands and models commonly available in Mexico.
     *
     * @var array<int, array{brand: string, models: array<int, string>}>
     */
    private array $catalogs = [
        ['brand' => 'Acura', 'models' => ['Integra', 'ILX', 'TL', 'TSX', 'ZDX', 'ADX']],
        ['brand' => 'Alfa Romeo', 'models' => ['Giulia', 'Stelvio', 'Tonale', '4C']],
        ['brand' => 'Audi', 'models' => ['Q3', 'Q5', 'Q7', 'Q8', 'A3', 'A4', 'A5', 'A6', 'A7', 'e-tron']],
        ['brand' => 'Bmw', 'models' => ['Serie 1', 'Serie 2', 'Serie 3', 'Serie 4', 'Serie 5', 'Serie 7', 'X1', 'X3', 'X5', 'X7', 'i4', 'iX']],
        ['brand' => 'Baic', 'models' => ['X7', 'EU5', 'BJ30', 'BJ60', 'BJ80']],
        ['brand' => 'Buick', 'models' => ['Encore', 'Encore GX', 'Envision', 'Enclave', 'GL8']],
        ['brand' => 'BYD', 'models' => ['Dolphin', 'Dolphin Mini', 'Yuan Plus', 'Seal', 'Song Plus', 'Shark', 'Han', 'Tang']],
        ['brand' => 'Cadillac', 'models' => ['CT4', 'CT5', 'XT4', 'XT5', 'XT6', 'Escalade', 'Lyriq']],
        ['brand' => 'Changan', 'models' => ['Alsvin', 'CS35 Plus', 'CS55 Plus', 'CS75 Plus', 'CS85', 'CS95', 'Hunter', 'UNI-T', 'UNI-K']],
        ['brand' => 'Chirey', 'models' => ['Tiggo 5X', 'Tiggo 7', 'Tiggo 8', 'Arrizo 8', 'Tiggo 8 Pro e+', 'Tiggo 9']],
        ['brand' => 'Cupra', 'models' => ['Ateca', 'Formentor', 'Leon', 'Born', 'Terramar', 'Tavascan']],
        ['brand' => 'Dodge', 'models' => ['Hornet', 'Viper', 'Neon', 'Avenger', 'Grand Caravan']],
        ['brand' => 'Fiat', 'models' => ['Mobi', 'Argo', 'Pulse', 'Fastback', '500', '500X', 'Ducato', 'Fiorino', 'Strada']],
        ['brand' => 'Geely', 'models' => ['Coolray', 'Emgrand', 'Geometry C', 'Monjaro', 'Okavango', 'Starray']],
        ['brand' => 'Gmc', 'models' => ['Terrain', 'Acadia', 'Yukon', 'Canyon', 'Hummer EV']],
        ['brand' => 'Gwm', 'models' => ['Haval Dargo', 'Haval H9', 'Ora 03', 'Poer P500', 'Tank 700']],
        ['brand' => 'Honda', 'models' => ['Passport', 'Ridgeline', 'Insight', 'e:Ny1', 'ZR-V']],
        ['brand' => 'Hyundai', 'models' => ['Ioniq 5', 'Ioniq 6', 'Santa Cruz', 'i10', 'Staria', 'Nexo']],
        ['brand' => 'Infiniti', 'models' => ['QX50', 'QX55', 'QX60', 'QX80', 'Q70', 'G35']],
        ['brand' => 'Jac', 'models' => ['E10X', 'E40X', 'JS2', 'T9', 'T9 EV']],
        ['brand' => 'Jaguar', 'models' => ['XE', 'XF', 'E-Pace', 'F-Pace', 'I-Pace', 'F-Type']],
        ['brand' => 'Jaecoo', 'models' => ['J5', 'J7', 'J8', '7 PHEV']],
        ['brand' => 'Jeep', 'models' => ['Wagoneer', 'Grand Wagoneer', 'Avenger', 'Commander', 'Willys']],
        ['brand' => 'Jetour', 'models' => ['X70', 'X70 Plus', 'X90 Plus', 'Dashing', 'T2', 'Traveller']],
        ['brand' => 'Kia', 'models' => ['K4', 'K5', 'Telluride', 'EV6', 'EV9', 'Niro', 'Niro EV']],
        ['brand' => 'Land Rover', 'models' => ['Defender', 'Discovery', 'Discovery Sport', 'Range Rover', 'Range Rover Sport', 'Range Rover Velar', 'Range Rover Evoque']],
        ['brand' => 'Lexus', 'models' => ['IS', 'UX', 'GX', 'LX', 'RZ', 'LS']],
        ['brand' => 'Lincoln', 'models' => ['Nautilus', 'Aviator', 'Navigator', 'MKZ', 'MKC', 'Continental']],
        ['brand' => 'Mazda', 'models' => ['CX-70', 'CX-80', 'CX-90', 'MX-30', 'Mazda6', 'CX-8']],
        ['brand' => 'Mercedes-Benz', 'models' => ['A-Class', 'CLA', 'C-Class', 'E-Class', 'S-Class', 'GLA', 'GLB', 'GLC', 'GLE', 'GLS', 'G-Class', 'Sprinter', 'Vito']],
        ['brand' => 'Mini', 'models' => ['Cooper', 'Countryman', 'Clubman', 'Paceman', 'Convertible', 'Aceman', 'John Cooper Works']],
        ['brand' => 'Mini Cooper', 'models' => ['Cooper', 'Countryman', 'Clubman', 'Paceman', 'Convertible', 'Aceman', 'John Cooper Works']],
        ['brand' => 'Mitsubishi', 'models' => ['Xpander', 'Outlander Sport', 'Montero Sport', 'Eclipse', 'Eclipse Cross PHEV']],
        ['brand' => 'Omoda', 'models' => ['C5', 'C5 EV', 'C7', 'C7 PHEV', 'O5']],
        ['brand' => 'Peugeot', 'models' => ['208', '2008', '301', '3008', '508', '5008', 'Partner', 'Rifter', 'Expert', 'Boxer', 'Landtrek']],
        ['brand' => 'Porsche', 'models' => ['911', 'Cayenne', 'Cayman', 'Panamera', 'Taycan', '718 Boxster', '718 Cayman', 'Macan Electric']],
        ['brand' => 'Ram', 'models' => ['1200', 'ProMaster Rapid', 'ProMaster City', 'Chassis Cab']],
        ['brand' => 'Renault', 'models' => ['Arkana', 'Austral', 'Megane E-Tech', 'Master', 'Kangoo', 'Trafic']],
        ['brand' => 'Seat', 'models' => ['Toledo', 'Mii', 'Alhambra', 'Tarraco e-Hybrid']],
        ['brand' => 'Subaru', 'models' => ['Impreza', 'WRX', 'Crosstrek', 'Forester', 'Outback', 'Ascent', 'BRZ', 'Legacy']],
        ['brand' => 'Suzuki', 'models' => ['Ciaz', 'XL7', 'S-Presso', 'Fronx', 'Celerio']],
        ['brand' => 'Tesla', 'models' => ['Model S', 'Model X', 'Model Y', 'Model 3', 'Roadster', 'Semi']],
        ['brand' => 'Toyota', 'models' => ['Land Cruiser', 'Land Cruiser Prado', 'bZ4X', 'Sienna', 'Venza', 'Crown', 'Proace']],
        ['brand' => 'Volkswagen', 'models' => ['ID.4', 'ID. Buzz', 'Atlas', 'Arteon', 'Passat', 'Amarok', 'Crafter']],
        ['brand' => 'Volvo', 'models' => ['S90', 'V40', 'V60', 'V90', 'XC40', 'XC60', 'XC90', 'EX30', 'EX90', 'C40']],
    ];

    public function run(): void
    {
        $nextBrandSortOrder = ((int) CarBrand::query()->max('sort_order')) + 1;

        foreach ($this->catalogs as $catalog) {
            $brand = CarBrand::query()->firstOrCreate(
                ['slug' => Str::slug($catalog['brand'])],
                [
                    'name' => $catalog['brand'],
                    'sort_order' => $nextBrandSortOrder++,
                ],
            );

            $nextModelSortOrder = ((int) CarModel::query()->where('brand_id', $brand->getKey())->max('sort_order')) + 1;

            foreach (array_values(array_unique($catalog['models'])) as $modelName) {
                CarModel::query()->firstOrCreate(
                    [
                        'brand_id' => $brand->getKey(),
                        'slug' => Str::slug($modelName),
                    ],
                    [
                        'name' => $modelName,
                        'sort_order' => $nextModelSortOrder++,
                    ],
                );
            }
        }
    }
}
