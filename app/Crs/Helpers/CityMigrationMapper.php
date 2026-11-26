<?php

namespace App\Crs\Helpers;

/**
 * Maps old city column values to new city_new values for migration.
 *
 * Output format matches CountryHelper::citiesForCountry() exactly so
 * migrated values work with the Filament city select.
 */
class CityMigrationMapper
{
    /**
     * Explicit mappings: old_value => new_value (single city) or array of cities.
     * Uses package's Egypt city names where possible (Cairo, Alexandria, Giza, etc.).
     */
    protected static array $map = [
        // Cairo and region
        'Cairo' => 'Cairo',
        'Cairo City' => 'Cairo',
        'Cairo New City' => 'Cairo',
        'Cairo Old City' => 'Cairo',
        'New Cairo' => 'Cairo',
        'Old Cairo' => 'Cairo',
        'Maadi' => 'Cairo',
        'Heliopolis' => 'Cairo',
        'Zamalek' => 'Cairo',
        'Downtown Cairo' => 'Cairo',
        'Nasr City' => 'Cairo',

        // Alexandria and region
        'Alexandria' => 'Alexandria',
        'Alexandria City' => 'Alexandria',
        'Alexandria New City' => 'Alexandria',
        'Alexandria Old City' => 'Alexandria',
        'New Alexandria' => 'Alexandria',
        'Old Alexandria' => 'Alexandria',
        'Montaza' => 'Alexandria',
        'Montaza City' => 'Alexandria',
        'Smouha' => 'Alexandria',
        'Smouha City' => 'Alexandria',
        'Sidi Gaber' => 'Alexandria',
        'Sidi Gaber City' => 'Alexandria',
        'Raml Station' => 'Alexandria',
        'Raml Station City' => 'Alexandria',
        'Miami' => 'Miami',
        'Miami City' => 'Miami',
        'Mandara' => 'Alexandria',
        'Mandara City' => 'Alexandria',
        'Qabbari' => 'Alexandria',
        'Qabbari City' => 'Alexandria',
        'Dekheila' => 'Alexandria',
        'Dekheila City' => 'Alexandria',
        'Borg El Arab' => 'Alexandria',
        'Borg El Arab City' => 'Alexandria',
        'Borg El Arab New City' => 'Alexandria',
        'Amreya' => 'Alexandria',
        'Amreya City' => 'Alexandria',
        'King Mariout' => 'Alexandria',
        'King Mariout City' => 'Alexandria',

        // Giza and region
        'Giza' => 'Giza',
        'Giza City' => 'Giza',
        'Giza New City' => 'Giza',
        'Giza Old City' => 'Giza',
        'New Giza' => 'Giza',
        'Old Giza' => 'Giza',
        '6th of October City' => 'Giza',
        '6th of October' => 'Giza',
        'Sheikh Zayed City' => 'Giza',
        'Sheikh Zayed' => 'Giza',
        'Imbaba' => 'Giza',
        'Imbaba City' => 'Giza',
        'Dokki' => 'Giza',
        'Dokki City' => 'Giza',
        'Mohandessin' => 'Giza',
        'Mohandessin City' => 'Giza',
        'Agouza' => 'Giza',
        'Agouza City' => 'Giza',
        'Faisal' => 'Giza',
        'Faisal City' => 'Giza',
        'Haram' => 'Giza',
        'Haram City' => 'Giza',
        'Kirdasa' => 'Giza',
        'Kirdasa City' => 'Giza',
        'Ausim' => 'Giza',
        'Ausim City' => 'Giza',
        'Al Badrasheen' => 'Giza',
        'Al Badrasheen City' => 'Giza',
        'Hawamdiya' => 'Giza',
        'Hawamdiya City' => 'Giza',
        'El-Hawamdiya' => 'Giza',
        'Saff' => 'Giza',
        'Saff City' => 'Giza',
        'Atfih' => 'Giza',
        'Atfih City' => 'Giza',
        'Abu El Numrus' => 'Giza',
        'Abu El Numrus City' => 'Giza',

        // Port Said, Suez, Ismailia
        'Port Said' => 'Bur Said',
        'Port Said City' => 'Bur Said',
        'Port Said East' => 'Bur Said',
        'Port Said West' => 'Bur Said',
        'Port Fouad' => 'Bur Said',
        'Suez' => 'Suez',
        'Suez City' => 'Suez',
        'Arbaeen' => 'Suez',
        'Attaka' => 'Suez',
        'Ganayen' => 'Suez',
        'New Suez' => 'Suez',
        'Suez Old City' => 'Suez',
        'Suez New City' => 'Suez',
        'Ismailia' => 'Ismaïlia',
        'Ismailia City' => 'Ismaïlia',
        'Fayed' => 'Ismaïlia',
        'Fayed City' => 'Ismaïlia',
        'Qantara Sharq' => 'Ismaïlia',
        'Qantara Sharq City' => 'Ismaïlia',
        'Qantara Gharb' => 'Ismaïlia',
        'Qantara Gharb City' => 'Ismaïlia',
        'El Tal El Kabir' => 'Ismaïlia',
        'El Tal El Kabir City' => 'Ismaïlia',
        'Abu Suweir' => 'Ismaïlia',
        'Abu Suweir City' => 'Ismaïlia',
        'Ismailia New City' => 'Ismaïlia',
        'Ismailia Old City' => 'Ismaïlia',

        // Delta and governorates
        'Shubra El-Kheima' => 'Cairo',
        'El-Mahalla El-Kubra' => 'El Mansura',
        'El Mahalla El Kubra' => 'El Mansura',
        'El Mahalla El Kubra City' => 'El Mansura',
        'Mansoura' => 'El Mansura',
        'Mansoura City' => 'El Mansura',
        'Tanta' => 'Tanta',
        'Tanta City' => 'Tanta',
        'Kafr El Zayat' => 'Tanta',
        'Kafr El Zayat City' => 'Tanta',
        'Zifta' => 'Tanta',
        'Zifta City' => 'Tanta',
        'Samannoud' => 'Tanta',
        'Samannoud City' => 'Tanta',
        'El Santa' => 'Tanta',
        'El Santa City' => 'Tanta',
        'Basyoun' => 'Tanta',
        'Basyoun City' => 'Tanta',
        'Asyut' => 'Asyut',
        'Fayoum' => 'El Faiyum',
        'El Fayoum' => 'El Faiyum',
        'New Fayoum City' => 'El Faiyum',
        'New Fayoum' => 'El Faiyum',
        'Fayoum City' => 'El Faiyum',
        'Zagazig' => 'Zagazig',
        'Zagazig City' => 'Zagazig',
        'Zagazig New City' => 'Zagazig',
        'Zagazig Old City' => 'Zagazig',
        'Bilbais' => 'Zagazig',
        'Bilbais City' => 'Zagazig',
        'Minya El Kamh' => 'Zagazig',
        'Minya El Kamh City' => 'Zagazig',
        'Abu Hammad' => 'Zagazig',
        'Abu Hammad City' => 'Zagazig',
        'Heyha' => 'Zagazig',
        'Heyha City' => 'Zagazig',
        'Kafr Saqr' => 'Zagazig',
        'Kafr Saqr City' => 'Zagazig',
        'Abu Kabir' => 'Zagazig',
        'Abu Kabir City' => 'Zagazig',
        'Faqus' => 'Zagazig',
        'Faqus City' => 'Zagazig',
        'Qenayat' => 'Zagazig',
        'Qenayat City' => 'Zagazig',
        'Aswan' => 'Aswan',
        'Aswan City' => 'Aswan',
        'Aswan New City' => 'Aswan',
        'New Aswan' => 'Aswan',
        'Aswan Old City' => 'Aswan',
        'Old Aswan' => 'Aswan',
        'Edfu' => 'Kom Ombo',
        'Edfu City' => 'Kom Ombo',
        'Idfu' => 'Kom Ombo',
        'Kom Ombo' => 'Kom Ombo',
        'Kom Ombo City' => 'Kom Ombo',
        'Daraw' => 'Kom Ombo',
        'Daraw City' => 'Kom Ombo',
        'Nasr El Nuba' => 'Aswan',
        'Nasr El Nuba City' => 'Aswan',
        'Abu Simbel' => 'Aswan',
        'Abu Simbel City' => 'Aswan',
        'Minya' => 'El Minya',
        'El-Minya' => 'El Minya',
        'El Minya' => 'El Minya',
        'New Minya City' => 'El Minya',
        'Minya City' => 'El Minya',
        'New Minya' => 'El Minya',
        'Samalut' => 'Samalut',
        'Samalut City' => 'Samalut',
        'Beni Mazar' => 'Beni Mazar',
        'Beni Mazar City' => 'Beni Mazar',
        'Matay' => 'El Minya',
        'Matay City' => 'El Minya',
        'Maghagha' => 'El Minya',
        'El Edwa' => 'El Minya',
        'El Idwa' => 'El Minya',
        'Al Idwa' => 'El Minya',
        'Deir Mawas' => 'El Minya',
        'Damanhur' => 'Damanhûr',
        'Damanhur City' => 'Damanhûr',
        'Damanhur New City' => 'Damanhûr',
        'Damanhur Old City' => 'Damanhûr',
        'Kafr El Dawwar' => 'Damanhûr',
        'Kafr El Dawwar City' => 'Damanhûr',
        'Kom Hamada' => 'Damanhûr',
        'Kom Hamada City' => 'Damanhûr',
        'Itay El Barud' => 'Damanhûr',
        'Itay El Barud City' => 'Damanhûr',
        'Etay El Barud' => 'Damanhûr',
        'Abu Hummus' => 'Damanhûr',
        'Abu Hummus City' => 'Damanhûr',
        'Hosh Issa' => 'Damanhûr',
        'Hosh Issa City' => 'Damanhûr',
        'Rashid' => 'Rashid',
        'Rashid City' => 'Rashid',
        'Kafr El Sheikh' => 'Kafr el Sheikh',
        'Kafr El Sheikh City' => 'Kafr el Sheikh',
        'Kafr El Sheikh New City' => 'Kafr el Sheikh',
        'Kafr El Sheikh Old City' => 'Kafr el Sheikh',
        'Desouk' => 'Kafr el Sheikh',
        'Desouk City' => 'Kafr el Sheikh',
        'Fuwwah' => 'Kafr el Sheikh',
        'Fuwwah City' => 'Kafr el Sheikh',
        'Metoubes' => 'Kafr el Sheikh',
        'Metoubes City' => 'Kafr el Sheikh',
        'Qallin' => 'Kafr el Sheikh',
        'Qallin City' => 'Kafr el Sheikh',
        'Biyala' => 'Kafr el Sheikh',
        'Biyala City' => 'Kafr el Sheikh',
        'Sidi Salim' => 'Kafr el Sheikh',
        'Sidi Salim City' => 'Kafr el Sheikh',
        'Hamool' => 'Kafr el Sheikh',
        'Hamool City' => 'Kafr el Sheikh',
        'Baltim' => 'Kafr el Sheikh',
        'Baltim City' => 'Kafr el Sheikh',
        'Arish' => 'El Arish',
        'El Arish' => 'El Arish',
        'Arish City' => 'El Arish',
        'Arish New City' => 'El Arish',
        'Arish Old City' => 'El Arish',
        'Rafah' => 'Gaza City',
        'Rafah City' => 'Gaza City',
        'Sheikh Zuweid' => 'El Arish',
        'Sheikh Zuweid City' => 'El Arish',
        'Bir El Abd' => 'El Arish',
        'Bir El Abd City' => 'El Arish',
        'Nekhel' => 'El Arish',
        'Nekhel City' => 'El Arish',
        'Ash Shekh Zayid' => 'El Arish',
        'El Tor City' => 'El Tur',
        'El Tor' => 'El Tur',
        'El Tor New City' => 'El Tur',
        'El Tor Old City' => 'El Tur',
        'Dahab' => 'El Tur',
        'Dahab City' => 'El Tur',
        'Nuweiba' => 'El Tur',
        'Nuweiba City' => 'El Tur',
        'Saint Catherine' => 'El Tur',
        'Saint Catherine City' => 'El Tur',
        'Sharm El Sheikh' => 'El Tur',
        'Sharm El Sheikh City' => 'El Tur',
        'Taba' => 'El Tur',
        'Taba City' => 'El Tur',
        'Siwa Oasis' => 'Siwa',
        'Siwa' => 'Siwa',
        'Siwa City' => 'Siwa',
        'Marsa Matruh' => 'Matruh',
        'Marsa Matruh City' => 'Matruh',
        'El Alamein' => 'El Alamein',
        'El Alamein City' => 'El Alamein',
        'Salloum' => 'Salum',
        'Salloum City' => 'Salum',
        'Salum' => 'Salum',
        'Fuka' => 'Matruh',
        'Fuka City' => 'Matruh',
        'El Hamam' => 'Matruh',
        'El Hamam City' => 'Matruh',
        'Luxor' => 'Luxor',
        'Luxor City' => 'Luxor',
        'Luxor Old City' => 'Luxor',
        'Luxor New City' => 'Luxor',
        'New Luxor' => 'Luxor',
        'Old Luxor' => 'Luxor',
        'Qurna' => 'Luxor',
        'Qurna City' => 'Luxor',
        'Armant' => 'Luxor',
        'Armant City' => 'Luxor',
        'Esna' => 'Isna',
        'Esna City' => 'Isna',
        'El Bayadiya' => 'Luxor',
        'El Bayadiya City' => 'Luxor',
        'Qena' => 'Qena',
        'Qena City' => 'Qena',
        'Qus' => 'Qena',
        'Qus City' => 'Qena',
        'Naqada' => 'Qena',
        'Naqada City' => 'Qena',
        'Farshut' => 'Qena',
        'Farshut City' => 'Qena',
        'Deshna' => 'Qena',
        'Deshna City' => 'Qena',
        'Abu Tesht' => 'Qena',
        'Abu Tesht City' => 'Qena',
        'El Waqf' => 'Qena',
        'El Waqf City' => 'Qena',
        'Qift' => 'Qena',
        'Qift City' => 'Qena',
        'Sohag' => 'Sohag',
        'Sohag City' => 'Sohag',
        'Akhmim' => 'Sohag',
        'Akhmim City' => 'Sohag',
        'Girga' => 'Girga',
        'Tahta' => 'Sohag',
        'Tahta City' => 'Sohag',
        'Gerga' => 'Girga',
        'Maragha' => 'Sohag',
        'Maragha City' => 'Sohag',
        'Tima' => 'Sohag',
        'Tima City' => 'Sohag',
        'El-Balyana' => 'Sohag',
        'El Balyana City' => 'Sohag',
        'Dar El Salam' => 'Sohag',
        'Dar El Salam City' => 'Sohag',
        'Saqultah' => 'Sohag',
        'Saqultah City' => 'Sohag',
        'Gazirat Shandawil' => 'Sohag',
        'Gheena' => 'Qena',
        'Banha' => 'Benha',
        'Banha City' => 'Benha',
        'Talkha' => 'El Mansura',
        'Talkha City' => 'El Mansura',
        'Mit Ghamr' => 'El Mansura',
        'Mit Ghamr City' => 'El Mansura',
        'Dikirnis' => 'El Mansura',
        'Aga' => 'El Mansura',
        'Sinbillawain' => 'El Mansura',
        'Minya El Kamh' => 'Zagazig',
        'Tamiyyah' => 'El Faiyum',
        'Shirbin' => 'Shibin el Kom',
        'Shirbin City' => 'Shibin el Kom',
        'Bilqas' => 'Shibin el Kom',
        'Bilqas City' => 'Shibin el Kom',
        'Nabaroh' => 'Dumyat',
        'Nabaroh City' => 'Dumyat',
        'Gamasa' => 'Dumyat',
        'Gamasa City' => 'Dumyat',
        'Kafr El Batikh' => 'Dumyat',
        'Kafr El Batikh City' => 'Dumyat',
        'Kafr Saad' => 'Dumyat',
        'Kafr Saad City' => 'Dumyat',
        'Faraskur' => 'Dumyat',
        'Faraskur City' => 'Dumyat',
        'Damietta' => 'Dumyat',
        'New Damietta' => 'Dumyat',
        'Damietta New City' => 'Dumyat',
        'Damietta Old City' => 'Dumyat',
        'Damietta City' => 'Dumyat',
        'Shibin El Kom' => 'Shibin el Kom',
        'Shibin El Kom City' => 'Shibin el Kom',
        'Shebin El Kom' => 'Shibin el Kom',
        'Shebin El Kom City' => 'Shibin el Kom',
        'Menouf' => 'Shibin el Kom',
        'Menouf City' => 'Shibin el Kom',
        'Ashmun' => 'Shibin el Kom',
        'Ashmun City' => 'Shibin el Kom',
        'Tala' => 'Shibin el Kom',
        'Tala City' => 'Shibin el Kom',
        'El Bagour' => 'Shibin el Kom',
        'El Bagour City' => 'Shibin el Kom',
        'Sers El Layan' => 'Shibin el Kom',
        'Sers El Layan City' => 'Shibin el Kom',
        'Mallawi' => 'Mallawi',
        'Mallawi City' => 'Mallawi',
        'Abu Qurqas' => 'Mallawi',
        'Abu Qurqas City' => 'Mallawi',
        'Beni Suef' => 'Beni Suef',
        'Beni Suef City' => 'Beni Suef',
        'New Beni Suef City' => 'Beni Suef',
        'New Beni Suef' => 'Beni Suef',
        'Ramadan City' => 'Cairo',
        'Tamiya' => 'El Faiyum',
        'Tamia' => 'El Faiyum',
        'Maghagha' => 'El Minya',
        'Biba' => 'Beni Suef',
        'Fashn' => 'El Faiyum',
        'El Fashn' => 'El Faiyum',
        'Al Fashn' => 'El Faiyum',
        'Samasta' => 'El Faiyum',
        'Bush' => 'Beni Suef',
        'Abshaway' => 'El Faiyum',
        'Sanhoor' => 'El Faiyum',
        'Yousef Sadik' => 'El Faiyum',
        'Ibsheway' => 'El Faiyum',
        'Itsa' => 'El Faiyum',
        'Etsa' => 'El Faiyum',
        'Atsa' => 'El Faiyum',
        'Sumasta' => 'El Faiyum',
        'El Wasta' => 'Beni Suef',
        'Al Wasta' => 'Beni Suef',
        'Sa El Hagar' => 'Damanhûr',
        'Abnub' => 'Asyut',
        'El-Ayat' => 'Giza',
        'Tamiyyah' => 'El Faiyum',
        'Dairut' => 'Asyut',
        'Sinnuris' => 'El Faiyum',
        'Quesna' => 'Shibin el Kom',

        // Palestine / Gaza / West Bank
        'Gaza' => 'Gaza City',
        'Gaza Strip' => 'Gaza City',
        'Gaza Strip ' => 'Gaza City',
        'Gaza Strip (North)' => 'Gaza City',
        'Gaza Strip (South)' => 'Gaza City',
        'Gaza Strip/ Al Mawasi' => 'Gaza City',
        'Al-Mawasi – Southern Gaza Strip' => 'Gaza City',
        'Al-Mawasi' => 'Gaza City',
        'North Gaza' => 'Gaza City',
        'North Gaza (Gaza Governrate)' => 'Gaza City',
        'South Gaza' => 'Gaza City',
        'IDPS Camps North Gaza' => 'Gaza City',
        'Camp of Nusairat and Jabalya' => 'Gaza City',
        'Nusairat & Dairalbalah camps' => 'Gaza City',
        'North Gaza . Jabalya School' => 'Gaza City',
        'Halawa Camp, Jabalya, & Gaza' => 'Gaza City',
        'Gaza Strip, Jabalia, North Gaza' => 'Gaza City',
        'Muwasi, Khan Younis' => 'Gaza City',
        'Khan Younis' => 'Gaza City',
        'Muwasi' => 'Gaza City',
        'Halawa Camp' => 'Gaza City',
        'Jabalya' => 'Gaza City',
        'Nusairat' => 'Gaza City',
        'Dairalbalah' => 'Gaza City',
        'Jabalia  Rafah' => 'Gaza City',
        'Palestine' => 'Jerusalem',
        'Jerusalem' => 'Jerusalem',
        'West Bank' => 'Ramallah',
        'the West Bank' => 'Ramallah',
        'Qudus : Al Aqsa' => 'Ramallah',
        'Jabalia' => 'Gaza City',
        'Rafah' => 'Gaza City',
        'Rafah Crossing' => 'Gaza City',
        'Rafah Crossing/ going to Gaza' => 'Gaza City',
        'Deir Albalh' => 'Gaza City',
        'Nablus' => 'Nablus',
        'Saida City' => 'Ramallah',
        'Saida city' => 'Ramallah',

        // Jordan
        'Amman' => 'Amman',
        'Amaan' => 'Amman',
        'Irbid' => 'Irbid',
        'Jerash' => 'Irbid',
        'Az Zarqa' => 'Az Zarqa',
        'Al Zarqaa' => 'Az Zarqa',
        'Al Mafraq' => 'Al Mafraq',
        'Madaba' => 'Amman',

        // Turkey (country → capital)
        'Turkey' => 'Ankara',
        'Turkiye' => 'Ankara',
        'Istanbul' => 'Istanbul',
        'Gaziantep' => 'Gaziantep',
        'GAZIANTEP' => 'Gaziantep',
        'Sanliurfa' => 'Istanbul',
        'Şanlıurfa' => 'Istanbul',
        'ÅžanlÄ±urfa' => 'Istanbul',
        'Urfa' => 'Istanbul',
        'Kilis' => 'Gaziantep',
        'Nizip/Kilis' => 'Gaziantep',
        'Syria-Tal Abyad' => 'Gaziantep',
        'Sanliurfa & TalAbyad' => 'Gaziantep',
        'TalAbyad' => 'Gaziantep',
        'Kilis in southern Turkey' => 'Gaziantep',
        'Northern Syria' => 'Damascus',
        'Northwest Syria' => 'Damascus',
        'Southern Turkiye' => 'Ankara',
        'northern Syria' => 'Damascus',
        'Southern Turkiye' => 'Ankara',
        'Northern Syrian camps - Nizip' => 'Gaziantep',
        'Kozer' => 'Kabul',
        'Ghanj Villages' => 'Kabul',
        'Kozer & Ghanj Villages, Takhar' => 'Kabul',

        // Ghana
        'Accra' => 'Accra',
        'Accra, Ghana' => 'Accra',
        'Kumasi' => 'Accra',
        'Ghana' => 'Accra',
        'Achiaman' => 'Accra',
        'Hobor' => 'Accra',
        'Sepe' => 'Accra',
        'Blue Top' => 'Accra',
        'Kasoa in the Central Region' => 'Accra',

        // Ivory Coast
        'Abidjan' => 'Abidjan',

        // Kenya
        'Nairobi' => 'Nairobi',
        'Wajir' => 'Nairobi',
        'Wajir County' => 'Nairobi',
        'Wajir Town' => 'Nairobi',
        'Majabow' => 'Nairobi',
        'Tarbaj Su-county' => 'Nairobi',
        'Tarbaj Sub-County' => 'Nairobi',
        'Tarbaj Subcounty' => 'Nairobi',
        'Kajaja One' => 'Nairobi',
        'Tororo in the East' => 'Kampala',
        'Yumbi District' => 'Kinshasa',
        'North Arwa District' => 'Nairobi',
        'Kasesi West' => 'Nairobi',
        'Kibwezi' => 'Nairobi',
        'Busunju' => 'Nairobi',
        'Seta' => 'Nairobi',
        'Kenya' => 'Nairobi',
        'Uganda' => 'Kampala',

        // Somalia
        'Mogadishu' => 'Mogadishu',
        'Galkacayo' => 'Mogadishu',
        'Galkacayo city' => 'Mogadishu',
        'Galkacayo town' => 'Mogadishu',
        'Galkacyo' => 'Mogadishu',
        'Galkayo' => 'Mogadishu',
        'Hobyo' => 'Mogadishu',
        'Hobyo town' => 'Mogadishu',
        'Mudug Region' => 'Mogadishu',
        'Mudug region' => 'Mogadishu',
        'Galmudug State' => 'Mogadishu',
        'Galmudug state' => 'Mogadishu',
        'Somalia' => 'Mogadishu',
        'Harhar IDP Camp/Galkacyo town' => 'Mogadishu',
        'Galkacyo District' => 'Mogadishu',

        // Pakistan
        'Karachi' => 'Karachi',
        'Sindh' => 'Karachi',
        'KPK' => 'Islamabad',
        'Islamabad' => 'Islamabad',
        'Rawalpindi' => 'Islamabad',
        'Lakki Marwat' => 'Islamabad',
        'Charsadda' => 'Islamabad',
        'Marwat' => 'Islamabad',
        'Upper Dir/Northern Pakistan' => 'Islamabad',
        'Orangi Town' => 'Karachi',
        'Korangi' => 'Karachi',
        'Malir' => 'Karachi',
        'Lyari' => 'Karachi',
        'Dadu' => 'Karachi',
        'Shikarpur' => 'Karachi',
        'District Dadu' => 'Karachi',
        'Sujawal' => 'Karachi',
        'Muhammad Yusuf Dal' => 'Karachi',

        // Bangladesh
        'Chittagong' => 'Chattogram',
        'Chittagong City' => 'Chattogram',
        'Rohingya Camp' => 'Chattogram',
        'Rohingya Refugee Camps' => 'Chattogram',
        'Rural Bangladesh' => 'Chattogram',
        'Cox\'s Bazar' => 'Chattogram',
        'Cox\'s Bazaar' => 'Chattogram',
        'Kutu palang Ukiya Coxs Bazar Bangladesh' => 'Chattogram',
        'Bangladesh Refugee Camps' => 'Chattogram',
        'Cox\'s Bazar camps in Bangladesh' => 'Chattogram',
        'Rohingya Camp 21' => 'Chattogram',
        'Rohingya camps: Jamtli Camp/Coxbazar' => 'Chattogram',
        'Rohynga/Burma' => 'Yangon',
        'Burma' => 'Yangon',
        'Myanmar' => 'Yangon',

        // Afghanistan
        'Kabul' => 'Kabul',
        'Herat' => 'Kabul',
        'Jalalabad' => 'Kabul',
        'Kunar' => 'Kabul',
        'Loghar Province' => 'Kabul',
        'Samagan Province' => 'Kabul',
        'Samangan' => 'Kabul',
        'Takhar Province' => 'Kabul',
        'Takhar' => 'Kabul',
        'Bazarak District' => 'Kabul',
        'Rostaq district' => 'Kabul',
        'Rustaq District of  Takhar Province' => 'Kabul',
        'Ghor and Banyan Provinces' => 'Kabul',
        'Ghor' => 'Kabul',
        'Banyan Provinces' => 'Kabul',
        'Kunduz' => 'Kabul',
        'Nangarhar' => 'Kabul',

        // Yemen (package uses: Sanaa, Taizz, Al Hudaydah, Marib)
        'Sana\'a' => 'Sanaa',
        'Sanaa' => 'Sanaa',
        'Marib' => 'Marib',
        'Alhudaidah' => 'Al Hudaydah',
        'Al Hudaydah' => 'Al Hudaydah',
        'Alhodaidah' => 'Al Hudaydah',
        'Al Hodaidah' => 'Al Hudaydah',
        'Taiz' => 'Taizz',
        'Governorates of Ma\'rib' => 'Sanaa',
        'Governorates of Ma\'rib and Taiz' => 'Sanaa',

        // Lebanon (country → capital)
        'Lebanon' => 'Beirut',
        'Beirut' => 'Beirut',
        'Sidon' => 'Beirut',
        'Arsal' => 'Beirut',
        'Tyre' => 'Beirut',
        'North Lebanon' => 'Beirut',
        'South Lebanon' => 'Beirut',
        'Chouf' => 'Beirut',
        'Beqaa' => 'Beirut',
        'Akkar' => 'Beirut',
        'Mount Lebanon' => 'Beirut',
        'mount Lebanon' => 'Beirut',
        'Arkoub' => 'Beirut',
        'Tyr' => 'Beirut',
        'Saida' => 'Beirut',

        // USA
        'Miami, Florida' => 'Miami',
        'Miami' => 'Miami',
        'Florida' => 'Miami',
        'Dallas' => 'Dallas',
        'Texas' => 'Dallas',
        'DFW' => 'Dallas',
        'Harlingen' => 'Dallas',
        'Raymondville' => 'Dallas',
        'Collin' => 'Dallas',
        'Rockwall' => 'Dallas',
        'Denton' => 'Dallas',
        'Tarrant' => 'Dallas',
        'Jackson Counties in Texas State' => 'Dallas',
        'Tampa' => 'Tampa',
        'Wisconsin' => 'Milwaukee',
        'Mountain View' => 'San Jose',

        // Mexico
        'Mexico City' => 'Mexico City',
        'Cuernavaca' => 'Mexico City',
        'Tecamac' => 'Mexico City',
        'PUEBLA STATE OF MEXICO' => 'Mexico City',

        // Sudan
        'Khartoum' => 'Khartoum',
        'Khartoum State' => 'Khartoum',

        // Nigeria
        'Abuja' => 'Abuja',
        'Nigeria' => 'Abuja',
        'Osun State' => 'Abuja',
        // Syria (country → capital)
        'Syria' => 'Damascus',
        'Idleb governorates' => 'Aleppo',
        'Fahil camp' => 'Aleppo',
        'Al-Sahara camp' => 'Aleppo',
        'Northern Syria, Country side of Idlib: Al-Maasarah Camp and  Al-Sarman Camp' => 'Aleppo',
        'Kilis state, city of Nezeb,TÃ¼rkiye  Idlib Governorate, Syria' => 'Gaziantep',
        'Multiple areas of Sana\'a' => 'Sanaa',
        'Sana\'a - Marib - Al Hodaidah' => ['Sanaa', 'Marib', 'Al Hudaydah'],
        'Al-Aqsa Mosque' => 'Jerusalem',
        'the Old City' => 'Jerusalem',
        'Jerusalem vilages' => 'Jerusalem',
        'North' => 'Gaza City',
        'Mutliple camps (Lebanese' => 'Beirut',
        'Syrian' => 'Damascus',
        'Palestinian' => 'Ramallah',
        'Jerash - multiple refugee camps: Gaza Camp' => ['Amman', 'Gaza City'],
        'Jerash-multiplerefugeecamps:GazaCamp' => ['Amman', 'Gaza City'],
        'Southern Turkiye and northern Syria' => ['Ankara', 'Damascus'],
        'Southern Turkiye & Northern Syria' => ['Ankara', 'Damascus'],
        'Kilis state, city of Nezeb,TÃ¼rkiye  Idlib Governorate, Syria' => ['Ankara', 'Damascus'],
        'Northern Syria, Country side of Idlib: Al-Maasarah Camp and  Al-Sarman Camp' => 'Damascus',

        // Morocco
        'Rabat' => 'Rabat',

        'Gambia' => 'Banjul',
        'Senegal' => 'Dakar',

        // Kyrgyz Republic
        'Kyrgyz Republic' => 'Bishkek',

        // Syria
        'Idleb' => 'Aleppo',
        'Idlib' => 'Aleppo',
        'Azaz' => 'Aleppo',
        'Sarmada' => 'Aleppo',
        'Atma' => 'Aleppo',

        // Al-Zaqzeq, Al-Masoura are not part of Alexandria - removed (-> unknown)

        'Greater Acra' => 'Accra',
        'Accra & Kumasi' => 'Accra',
        'Achiaman, Hobor, Accra' => 'Accra',
        'KÃ¼Ã§Ã¼kÃ§ekmece (Uyghur Refugees)' => 'Istanbul',
        'Ä°stanbul' => 'Istanbul',
        'MEXICO CITY' => 'Mexico City',
        'TOLUCA' => 'TOLUCA',
        'AragÃ³n Toluca' => 'TOLUCA',
    ];

    /**
     * Map an old city value to the new city_new format (array of city names).
     * Splits input by comma (and " and "), maps each part, removes duplicates.
     * Returns empty array if no mapping or value is empty/NULL.
     */
    public static function map(string $oldCity): array
    {
        $trimmed = trim($oldCity);
        if ($trimmed === '' || mb_strtoupper($trimmed) === 'NULL') {
            return [];
        }

        $parts = preg_split('/\s*[,;|&]\s*|\s+and\s+/i', $trimmed);
        $mapped = [];
        foreach ($parts as $part) {
            $part = trim(preg_replace('/^and\s+/i', '', trim($part)));
            if ($part === '' || mb_strtoupper($part) === 'NULL') {
                continue;
            }
            $result = static::mapSingle($part);
            foreach ((array) $result as $city) {
                $city = trim($city);
                if ($city !== '' && ! in_array($city, $mapped)) {
                    $mapped[] = $city;
                }
            }
        }

        return array_values($mapped);
    }

    /**
     * Map a single token (no commas) to city name(s).
     *
     * @return array<int, string>
     */
    protected static function mapSingle(string $token): array
    {
        $trimmed = trim($token);
        if ($trimmed === '' || mb_strtoupper($trimmed) === 'NULL') {
            return [];
        }

        if (isset(static::$map[$trimmed])) {
            $mapped = static::$map[$trimmed];

            return is_array($mapped) ? $mapped : [$mapped];
        }

        $lower = mb_strtolower($trimmed);
        foreach (static::$map as $old => $new) {
            if (mb_strtolower($old) === $lower) {
                $mapped = static::$map[$old];

                return is_array($mapped) ? $mapped : [$mapped];
            }
        }

        $normalized = preg_replace('/\s+(city|old city|new city)$/i', '', $trimmed);
        $normalized = preg_replace('/^(new|old)\s+/i', '', $normalized);
        if ($normalized !== $trimmed && isset(static::$map[$normalized])) {
            $mapped = static::$map[$normalized];

            return is_array($mapped) ? $mapped : [$mapped];
        }

        $prefixMap = [
            'Dallas' => 'Dallas',
            'Gaza' => 'Gaza City',
            'Texas' => 'Dallas',
            'Mexico City' => 'Mexico City',
            'MEXICO CITY' => 'Mexico City',
            'TOLUCA' => 'TOLUCA',
            'Accra' => 'Accra',
            'Abidjan' => 'Abidjan',
            'Amman' => 'Amman',
            'Istanbul' => 'Istanbul',
            'Jerusalem' => 'Jerusalem',
            'West Bank' => 'Ramallah',
            'the West Bank' => 'Ramallah',
            'Kabul' => 'Kabul',
            'Karachi' => 'Karachi',
            'Sindh' => 'Karachi',
            'KPK' => 'Islamabad',
            'Nairobi' => 'Nairobi',
            'Wajir' => 'Nairobi',
            'Mogadishu' => 'Mogadishu',
            'Galkac' => 'Mogadishu',
            'Cairo' => 'Cairo',
            'Alexandria' => 'Alexandria',
            'Uganda' => 'Kampala',
            'Gambia' => 'Banjul',
            'Senegal' => 'Dakar',
            'Myanmar' => 'Yangon',
            'Burma' => 'Yangon',
            'Lebanon' => 'Beirut',
            'Syria' => 'Damascus',
            'Turkey' => 'Ankara',
            'Turkiye' => 'Ankara',
        ];
        foreach ($prefixMap as $prefix => $city) {
            if (stripos($trimmed, $prefix) === 0 || stripos($trimmed, $prefix.',') === 0 || stripos($trimmed, $prefix.' ') === 0) {
                return [$city];
            }
        }

        return ['unknown'];
    }

    /**
     * Map old city to new format, resolving to exact package city names for the given country.
     * Ensures output matches CountryHelper::citiesForCountry() format.
     *
     * @return array<int, string>
     */
    public static function mapForCountry(string $oldCity, string $countryCode): array
    {
        $raw = static::map($oldCity);
        if (empty($raw)) {
            return [];
        }

        $packageNames = CountryHelper::cityNamesForCountry($countryCode);
        if (empty($packageNames)) {
            return $raw;
        }

        $resolved = [];
        foreach ($raw as $candidate) {
            $exact = static::findBestPackageMatch($candidate, $packageNames);
            $resolved[] = $exact ?? $candidate;
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Find best package match for a candidate (case-insensitive, trim).
     */
    protected static function findBestPackageMatch(string $candidate, array $packageNames): ?string
    {
        $c = mb_strtolower(trim($candidate));
        foreach ($packageNames as $name) {
            if (mb_strtolower($name) === $c) {
                return $name;
            }
        }

        return null;
    }
}
