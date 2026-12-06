<?php
/**
 * utbn-backend/lib/jordan_locations.php
 *
 * Small, controlled location taxonomy shared by students (users) and
 * companies (partners) -- governorate -> [areas]. Deliberately a PHP
 * constant, not a new DB table: this is a small, effectively-static
 * reference list, not a growing relational entity.
 *
 * Display/storage only. Never used to filter, rank, or decide whether a
 * company/student appears in Career Fit or any matching feature -- that
 * canonical relationship is company_opportunities.path_id /
 * user_selected_path.path_id, unrelated to location.
 */

const QOYNE_JORDAN_LOCATIONS = [
  "Amman" => ["Abdali", "Abdoun", "Jabal Amman", "Jabal Al-Hussein", "Shmeisani", "Swaifieh", "Khalda", "Tla' Al-Ali", "Sweileh", "Marka", "Sahab"],
  "Zarqa" => ["Zarqa City", "Russeifa", "Hashemiyah"],
  "Irbid" => ["Irbid City", "Ramtha", "Al-Husn"],
  "Aqaba" => ["Aqaba City"],
  "Balqa" => ["Salt"],
  "Madaba" => ["Madaba City"],
  "Karak" => ["Karak City"],
  "Mafraq" => ["Mafraq City"],
  "Jerash" => ["Jerash City"],
  "Ajloun" => ["Ajloun City"],
  "Tafilah" => ["Tafilah City"],
  "Ma'an" => ["Ma'an City"],
];

function qoyne_jordan_location_is_valid(?string $governorate, ?string $area): bool {
  if ($governorate === null || $governorate === "") return false;
  if (!array_key_exists($governorate, QOYNE_JORDAN_LOCATIONS)) return false;
  if ($area === null || $area === "") return true;
  return in_array($area, QOYNE_JORDAN_LOCATIONS[$governorate], true);
}
