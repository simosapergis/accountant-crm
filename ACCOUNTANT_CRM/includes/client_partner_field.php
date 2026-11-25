<label for="client_partner_id">Συνεργάτης</label>
<select id="client_partner_id" name="partner_id">
    <option value="">Χωρίς συνεργάτη</option>
    <?php foreach ($clientPartnerOptions as $partnerId => $partnerName): ?>
        <option value="<?= (int)$partnerId ?>" <?= (string)$partnerId === (string)$selectedClientPartner ? 'selected' : '' ?>>
            <?= htmlspecialchars($partnerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        </option>
    <?php endforeach; ?>
</select>
