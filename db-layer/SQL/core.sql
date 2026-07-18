CREATE TABLE `api_audit_log` (
  `id` bigint(20) NOT NULL,
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp(),
  `api_key_id` int(11) DEFAULT NULL,
  `endpoint` varchar(150) NOT NULL,
  `http_method` varchar(10) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `status_code` int(11) NOT NULL,
  `request_summary` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_keys`
--

CREATE TABLE `api_keys` (
  `id` int(11) NOT NULL,
  `label` varchar(100) NOT NULL,
  `key_hash` char(64) NOT NULL COMMENT 'sha256 hex of the raw API key',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assets`
--

CREATE TABLE `assets` (
  `id` varchar(32) NOT NULL,
  `name` varchar(150) NOT NULL,
  `type` varchar(50) NOT NULL,
  `manufacturer` varchar(150) DEFAULT NULL,
  `location` varchar(150) DEFAULT NULL,
  `hot_work_permit_required` tinyint(1) NOT NULL DEFAULT 0,
  `loto_required` tinyint(1) NOT NULL DEFAULT 0,
  `qr_token` char(36) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `asset_chemical_hazards`
--

CREATE TABLE `asset_chemical_hazards` (
  `id` int(11) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `hazard` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `asset_nearby_equipment`
--

CREATE TABLE `asset_nearby_equipment` (
  `id` int(11) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `equipment` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `compliance_rules`
--

CREATE TABLE `compliance_rules` (
  `id` varchar(32) NOT NULL,
  `regulation` varchar(150) NOT NULL,
  `applies_to_type` varchar(50) NOT NULL,
  `requirement` text NOT NULL,
  `parameter` varchar(80) NOT NULL,
  `comparator` enum('<=','>=','==') NOT NULL,
  `required_value` decimal(12,3) NOT NULL,
  `practiced_from_doc_type` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contradictions`
--

CREATE TABLE `contradictions` (
  `id` int(11) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `parameter` varchar(80) NOT NULL,
  `severity` enum('moderate','critical') NOT NULL,
  `recommendation` text NOT NULL,
  `detected_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resolved` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contradiction_sources`
--

CREATE TABLE `contradiction_sources` (
  `id` int(11) NOT NULL,
  `contradiction_id` int(11) NOT NULL,
  `document_id` varchar(32) NOT NULL,
  `value` varchar(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `id` varchar(32) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `doc_type` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` mediumtext NOT NULL,
  `storage_path` varchar(500) DEFAULT NULL,
  `source_format` varchar(30) DEFAULT NULL COMMENT 'pdf, scanned_pdf, image, xlsx, eml, pid',
  `classification` varchar(50) DEFAULT NULL COMMENT 'auto document classification result',
  `personnel_id` int(11) DEFAULT NULL COMMENT 'author / inspector, from entity extraction',
  `version` int(11) NOT NULL DEFAULT 1,
  `superseded_by` varchar(32) DEFAULT NULL COMMENT 'version-aware document relationship',
  `ingested_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `document_parameters`
--

CREATE TABLE `document_parameters` (
  `id` int(11) NOT NULL,
  `document_id` varchar(32) NOT NULL,
  `param_key` varchar(80) NOT NULL,
  `param_value` decimal(12,3) NOT NULL,
  `unit` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `document_regulatory_refs`
--

CREATE TABLE `document_regulatory_refs` (
  `id` int(11) NOT NULL,
  `document_id` varchar(32) NOT NULL,
  `regulation` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `incidents`
--

CREATE TABLE `incidents` (
  `id` varchar(32) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `incident_date` date NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `root_cause` text DEFAULT NULL,
  `corrective_action` text DEFAULT NULL,
  `prevention` text DEFAULT NULL,
  `severity` enum('near_miss','minor','major','critical') NOT NULL DEFAULT 'minor',
  `is_resolved` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_events`
--

CREATE TABLE `maintenance_events` (
  `id` int(11) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `stage` varchar(50) NOT NULL COMMENT 'Installation, Commissioning, Inspection, Oil Leak, Repair, Failure, Replacement, Retirement, ...',
  `event_date` date NOT NULL,
  `description` text NOT NULL,
  `work_order_ref` varchar(50) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `personnel`
--

CREATE TABLE `personnel` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `role` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rag_chunks`
--

CREATE TABLE `rag_chunks` (
  `id` int(11) NOT NULL,
  `document_id` varchar(32) NOT NULL,
  `chunk_index` int(11) NOT NULL,
  `chunk_text` text NOT NULL,
  `faiss_vector_id` bigint(20) NOT NULL COMMENT 'row id inside the FAISS index on the FastAPI server',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `spare_parts`
--

CREATE TABLE `spare_parts` (
  `id` int(11) NOT NULL,
  `asset_id` varchar(32) NOT NULL,
  `part_no` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `stock` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `api_audit_log`
--
ALTER TABLE `api_audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `api_key_id` (`api_key_id`),
  ADD KEY `idx_audit_time` (`occurred_at`);

--
-- Indexes for table `api_keys`
--
ALTER TABLE `api_keys`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_api_key_hash` (`key_hash`);

--
-- Indexes for table `assets`
--
ALTER TABLE `assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_assets_qr_token` (`qr_token`),
  ADD KEY `idx_assets_type` (`type`);

--
-- Indexes for table `asset_chemical_hazards`
--
ALTER TABLE `asset_chemical_hazards`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ach_asset` (`asset_id`);

--
-- Indexes for table `asset_nearby_equipment`
--
ALTER TABLE `asset_nearby_equipment`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ane_asset` (`asset_id`);

--
-- Indexes for table `compliance_rules`
--
ALTER TABLE `compliance_rules`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `contradictions`
--
ALTER TABLE `contradictions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_contra_asset` (`asset_id`);

--
-- Indexes for table `contradiction_sources`
--
ALTER TABLE `contradiction_sources`
  ADD PRIMARY KEY (`id`),
  ADD KEY `contradiction_id` (`contradiction_id`),
  ADD KEY `document_id` (`document_id`);

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `personnel_id` (`personnel_id`),
  ADD KEY `superseded_by` (`superseded_by`),
  ADD KEY `idx_doc_asset` (`asset_id`),
  ADD KEY `idx_doc_type` (`doc_type`);
ALTER TABLE `documents` ADD FULLTEXT KEY `ftx_doc_content` (`title`,`content`);

--
-- Indexes for table `document_parameters`
--
ALTER TABLE `document_parameters`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_dp_doc` (`document_id`),
  ADD KEY `idx_dp_key` (`param_key`);

--
-- Indexes for table `document_regulatory_refs`
--
ALTER TABLE `document_regulatory_refs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_drr_doc` (`document_id`);

--
-- Indexes for table `incidents`
--
ALTER TABLE `incidents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inc_asset` (`asset_id`);
ALTER TABLE `incidents` ADD FULLTEXT KEY `ftx_inc_text` (`title`,`description`,`root_cause`);

--
-- Indexes for table `maintenance_events`
--
ALTER TABLE `maintenance_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_me_asset_date` (`asset_id`,`event_date`);

--
-- Indexes for table `personnel`
--
ALTER TABLE `personnel`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `rag_chunks`
--
ALTER TABLE `rag_chunks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rag_vector` (`faiss_vector_id`),
  ADD KEY `idx_rag_doc` (`document_id`);

--
-- Indexes for table `spare_parts`
--
ALTER TABLE `spare_parts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sp_asset` (`asset_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `api_audit_log`
--
ALTER TABLE `api_audit_log`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_keys`
--
ALTER TABLE `api_keys`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_chemical_hazards`
--
ALTER TABLE `asset_chemical_hazards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_nearby_equipment`
--
ALTER TABLE `asset_nearby_equipment`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contradictions`
--
ALTER TABLE `contradictions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contradiction_sources`
--
ALTER TABLE `contradiction_sources`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `document_parameters`
--
ALTER TABLE `document_parameters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `document_regulatory_refs`
--
ALTER TABLE `document_regulatory_refs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `maintenance_events`
--
ALTER TABLE `maintenance_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `personnel`
--
ALTER TABLE `personnel`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rag_chunks`
--
ALTER TABLE `rag_chunks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `spare_parts`
--
ALTER TABLE `spare_parts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `api_audit_log`
--
ALTER TABLE `api_audit_log`
  ADD CONSTRAINT `api_audit_log_ibfk_1` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `asset_chemical_hazards`
--
ALTER TABLE `asset_chemical_hazards`
  ADD CONSTRAINT `asset_chemical_hazards_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `asset_nearby_equipment`
--
ALTER TABLE `asset_nearby_equipment`
  ADD CONSTRAINT `asset_nearby_equipment_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `contradictions`
--
ALTER TABLE `contradictions`
  ADD CONSTRAINT `contradictions_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `contradiction_sources`
--
ALTER TABLE `contradiction_sources`
  ADD CONSTRAINT `contradiction_sources_ibfk_1` FOREIGN KEY (`contradiction_id`) REFERENCES `contradictions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `contradiction_sources_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `documents_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `documents_ibfk_2` FOREIGN KEY (`personnel_id`) REFERENCES `personnel` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `documents_ibfk_3` FOREIGN KEY (`superseded_by`) REFERENCES `documents` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `document_parameters`
--
ALTER TABLE `document_parameters`
  ADD CONSTRAINT `document_parameters_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `document_regulatory_refs`
--
ALTER TABLE `document_regulatory_refs`
  ADD CONSTRAINT `document_regulatory_refs_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `incidents`
--
ALTER TABLE `incidents`
  ADD CONSTRAINT `incidents_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `maintenance_events`
--
ALTER TABLE `maintenance_events`
  ADD CONSTRAINT `maintenance_events_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rag_chunks`
--
ALTER TABLE `rag_chunks`
  ADD CONSTRAINT `rag_chunks_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `spare_parts`
--
ALTER TABLE `spare_parts`
  ADD CONSTRAINT `spare_parts_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
