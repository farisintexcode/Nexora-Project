<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M06: the IWK code lists a Rider chooses from in Task info. Labels keep the wording of the IWK list, including its
 * shortened ones. C29 and DR24 are not in that list. Existing codes keep their label.
 */
class RiderFlowReferenceSeeder extends Seeder
{
    /** Each list is one "CODE|Label" per line, in the order the Rider sees it. */
    private const LISTS = [
        'dr_code' => <<<'LIST'
DR01|Payment Made After DCA Visit
DR02|Promised To Pay
DR03|Refuse To Pay
DR04|Unable To Pay
DR05|Vacant Premise
DR06|Vacant Land
DR07|Abandon
DR08|No Toilet
DR09|Demolished
DR10|Building Burnt
DR11|Under Renovation
DR12|Prop Cannot Be Located
DR13|Under Liquidation
DR14|Further Explanation & Follow Up Required
DR15|Business Only Operated In The Evening
DR16|Requested For Installment Plan
DR17|Requested For Statement Of Account (SOA)
DR18|Requested For Copy Bill
DR19|Collected Postdated Cheques
DR20|Other Remarks, Please Specify In Remark Column
DR21|Domestic Usage (For Commercial Assignment Only)
DR22|Closed (Please Insert Total Of Visitation Into Column "Number Of Visitation")
DR23|Leave Message To Call
DR25|Tenant Claim Owner To Pay
DR26|Tenant Paid To Owner
DR27|New Tenant/Same Owner
DR28|Payment Is Outstanding But Claim Paid
DR29|Store, Without Signboard
DR30|Bankrupt/ Property Under Court Case
DR31|Bulk Billing
DR32|No Water Meter
DR33|Under Receivership
DR34|Cooling Tower Usage (For Commercial Assignment Only)
DR35|Owner Claim Tenant To Pay
DR36|Commercial Usage (For Domestic Assignment Only)
DR37|Customer Dispute On Charges
DR38|Nobody In The Area To Refer
DR39|Claim No Service Provided
DR40|Management Refuse To Cooperate
DR41|New Owner Refuse To Pay Previous Owner Outstanding
DR42|Customer Refuse To Meet DCA
DR43|Property Agent Refuse To Cooperate
DR44|Black Area
DR45|Political Parties Advise Customer Not To Pay IWK Charge
DR46|Not Received Bill
DR47|Claim Payed To Ist Tanker
DR48|Premise Occupy By Foreigner-Communication Issues
DR49|Owner Is In Overseas
DR50|Welfare Society-Can't Afford To Pay
DR51|Zombie Debts (The Whole Area/Building Is Abandone Or Abandone Project)
DR52|DROP
DR53|Property Sold & Current Name Under Old Owner
DR54|Property Under Government
LIST,
        'property_type' => <<<'LIST'
C1|Single Storey Shop House
C2|Double Storey Shop House
C3|3 Storey Shop House
C4|4 Storey Shop House
C5|5 Storey Shop House
C6|6 Storey Shop House
C7|Multi Storey Shop House
C8|Commercial Building
C9|Shopping Complex
C10|Commercial Podium
C11|Highrise Building
C12|TNB Substation
C13|Hospital
C14|Bank
C15|Embassy
C16|Showroom
C17|Hall
C18|Stadium
C19|Store
C20|Petrol Station
C21|Workshop / Service Station
C22|Food Court
C23|Fast Food Outlet
C24|Bazaar
C25|Market
C26|Supermarket
C27|Hypermarket
C28|Private School
C30|College
C31|Airport
C32|Sea Port
C33|Warehouse
C34|Railway Station
C35|Bus Station / Terminal
C36|Lorry Station / Terminal
C37|LRT Station
C38|Toll Booth
C39|Driving School Center
C40|Car Wash
C41|Parking Lot
C42|Public Swimming Pool
C43|Public Library
C44|Public Toilet
C45|Hotel
C46|Chalet
C47|Resort
C48|Cinema
C49|Zoo
C50|Museum
C51|Equestrian
C52|Sports Complex
C53|Theme Park
C54|Rest House
C55|Club House
C56|Golf Driving Range
C57|Golf Course
C58|Shooting Range
C59|Nature Park
C60|Light Industrial
C61|Treatment Plant - IWK
C62|Cemetery/Crematoriums
C63|Nursery (Plant)
C64|Abattoir
C65|Water Pump House
C66|Domestic Used as Commercial
C67|IWK's office
D1|LC Single Storey Terrace House
D2|LC Double Storey Terrace House
D3|Low Cost Flat
D4|LMC Single Storey Terrace Hse
D5|LMC Double Storey Terrace Hse
D6|Low Medium Cost Flat
D7|Low Medium Cost Apartment
D8|Single Storey Terrace House
D9|Double Storey Terrace House
D10|Triple Storey Terrace House
D11|1 1/2 Storey Terrace House
D12|2 1/2 Storey Terrace House
D13|3 1/2 Storey Terrace House
D14|Single Storey Bungalow
D15|Double Storey Bungalow
D16|Triple Storey Bungalow
D17|Single Storey Semi-D House
D18|Double Storey Semi-D House
D19|Triple Storey Semi-D House
D20|Town House
D21|Flat
D22|Apartment
D23|Service Apartment
D24|Condominium
D25|Villa
D26|Water house ("Rumah Air")
D27|Warden House
D28|Shop Lot Used as Domestic
D29|Kampung House
D30|Temporary Settlement
D31|Cluster House
D32|Dormitory/Hostel
D33|Squatters
G1|Government building
G2|Govt. Bldg used for Comme
G3|Commercial Bldg used for
G4|Government domestic class
G5|Government domestic class
G6|Government domestic class
G7|Government domestic class
G8|Government domestic class
G9|Government domestic class
G10|Government domestic class
G11|Government domestic class H
G12|Government domestic class I
I1|Industry With Effluent
I2|Industry Without Effluent
F1|Factory With Affluent
F2|Factory Without Affluent
E1|Mosque
E2|Surau
E3|Hindu Temple
E4|Chinese Temple
E5|Sikh Temple
E6|Siamise Temple
E7|Church
E8|Cemetery / Crematorium
E9|Orphanage
E10|Old Folks Home
E11|Charitable/Non-Profit Org.
V1|Future Development(New Area)
V2|Duplicate address
V3|Unsold Property
V4|Property does not exist
V5|Vacant Land
V6|Demolished
C68|Management Office
E12|Main Meter
E13|Hydrant Meter
E14|Rubbish Chute
E15|Workshed-Construction Meter
E16|Standpipe
E17|Garden tap
E18|Swimming pool
V7|Property Burnt
V8|Property Under Construction
V9|Property Under Renovation
D34|FELDA/FELCRA HOUSING
V10|QTRS/GOVT.P(1 BULK MTR-BILL GOVT.P)
D35|STUDIO HOUSE
I3|Warehouse-Industry
D36|GUARD HOUSE
D37|LC Single Storey Semi-D House
D38|2 1/2 Storey Detached House
C69|Team Building Kem (Commercial)
C70|Water Treatment Plant
C71|Parcel Account
D39|2 1/2 Storey Bungalow
C72|Farm
C73|Carpark-Multi Storey
C74|Driving School
C75|Stall
D40|Low Cost Townhouse
C76|SOHO (Small Office Home Office)
C77|Quarry
C78|Mining area
D41|Low Medium Cost Townhouse
C79|Petrol Station with food outlet
C80|Restaurant
C81|Telecommunication Substation
C82|Ferry Station / Terminal
D42|Low Cost Cluster House
C83|SOFO (Small Office Flexible Office)
C84|SOVO (Small Office Versatile Off)
C85|Taxi Station / Terminal
D43|4 Storey Bungalow
D44|One and Half Storey Bungalow
LIST,
        'business_nature' => <<<'LIST'
NB01|Hardware Shop
NB02|Tailor Shop
NB03|Laundry / Dry Cleaning
NB04|Malay Restaurant
NB05|Chinese Restaurant
NB06|Indian Restaurant
NB07|Western Restaurant
NB08|Middle East Restaurant
NB09|Japanese Restaurant
NB10|Korean Restaurant
NB11|Thai Restaurant
NB12|Fast Food Restaurant
NB13|Food Court
NB14|Canteen
NB15|Surau
NB16|Temple
NB17|Masjid
NB18|Church
NB19|Workshop
NB20|Car Service Centre
NB21|Car Accessories Shop
NB22|Car Wash
NB23|Car Park
NB24|Bicycle Shop / Repair
NB25|Motorbike Shop / Repair
NB26|Office
NB27|Bank
NB28|Accessories Shop
NB29|Lighting Shop
NB30|Electrical Shop
NB31|Liquors Shop
NB32|Sundry Shop
NB33|Poultry Shop
NB34|Prayer Shop
NB35|Provision Shop
NB36|Bridal Shop
NB37|Printing Shop
NB38|Watch / Clock Shop
NB39|Carpet Shop
NB40|Candy Shop
NB41|Pawn Shop
NB42|Handicraft Shop
NB43|Textile / Garment Shop
NB44|Book Store / Stationery Shop
NB45|Handphone / Telecommunication Shop
NB46|Barber Shop
NB47|Frame Shop
NB48|Pet Shop
NB49|Shoes Shop
NB50|IT Related Shop
NB51|Photo Shop
NB52|Music CD Shop
NB53|Scrap Shop
NB54|Video Shop
NB55|Frozen Food Shop
NB56|Toys Shop
NB57|Souvenir Shop
NB58|Travel Agency
NB59|Maid Agency
NB60|Job Placement Agency
NB61|Library
NB62|Public Hall
NB63|Plant Nursery
NB64|Public Toilet
NB65|Market
NB66|Pharmacy
NB67|Optician
NB68|Driving School
NB69|Used Car Dealer
NB70|Post Office
NB71|Gallery
NB72|Florist
NB73|Private Club
NB74|Goldsmith
NB75|Store
NB76|Boutique
NB77|Locksmith
NB78|Cinema
NB79|Customer Service Centre
NB80|Chinese Medical Hall
NB81|Fishing Equipment
NB82|Fruit Shop
NB83|Dancing School
NB84|Music School
NB85|Bus Station
NB86|Wholesale Outlet
NB87|Commercial Complex
NB88|Showroom
NB89|Bakery
NB90|Insurance Company
NB91|National Security
NB92|Healthcare Centre
NB93|Rehabilitation Centre
NB94|Day Care Centre
NB95|Sports Centre
NB96|Beauty Centre
NB97|Tuition Centre
NB98|Furniture Shop / Home Furnishing
NB99|Golf Club
NB100|Casket & Funeral Services
NB101|Charity Home
NB102|Old Folk Home
NB103|Petrol Station
NB104|Transportation Services
NB105|Hotel
NB106|Hostel
NB107|Chalet
NB108|Resort
NB109|Private School
NB110|Govt School
NB111|Religious School
NB112|Kindergarten
NB113|University
NB114|Private Clinic
NB115|Govt Clinic
NB116|Private Hospital
NB117|Govt Hospital
NB118|Internet Café
NB119|Pubs / Disco
NB120|Fitness Centre / Gymnasium
NB121|Recording Studio
NB122|Private College
NB123|Factory
NB124|Engineering Factory
NB125|Home Décor
NB126|Entertainment Outlet (I.E.Karoake)
NB127|Supermarket / Minimarket
NB128|Hypermarket
NB129|Departmental Store (Jaya Jusco,Sogo,Etc)
NB130|Gaming Outlet (Sports Toto,Magnum,Etc)
NB131|24 Hrs Sundry Shop (7 Eleven)
NB132|Courier Service Shop
NB133|New Car Dealer
NB134|Warehouse
NB135|Museum
NB136|Govt Bodies
NB137|Logistics (Shipping/Flight)
NB138|Saloon / Spa Centre
NB139|Cafe
NB140|Gas Shop
NB141|Spice Shop
NB142|Snack Shop
NB143|Ice Supplier
NB144|Todler Items Shop
NB145|Cleaning Services
NB146|Theme Park
LIST,
    ];

    public function run(): void
    {
        $rows = [];
        foreach (self::LISTS as $category => $list) {
            foreach (explode("\n", str_replace("\r", '', $list)) as $position => $line) {
                [$code, $label] = explode('|', $line, 2);
                $rows[] = ['public_id' => (string) Str::uuid7(), 'category' => $category, 'code' => $code, 'label' => $label, 'is_active' => true, 'sort_order' => $position + 1, 'metadata' => json_encode(['source' => 'IWK code list']), 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('reference_values')->insertOrIgnore($rows);
    }
}
