<?php

return [
    // Success notifications
    'ticket_created' => 'Ticket berhasil dibuat.',
    'ticket_updated' => 'Ticket berhasil diperbarui.',
    'ticket_deleted' => 'Ticket berhasil dihapus.',
    'ticket_pending' => 'Ticket berhasil diubah ke pending.',
    'ticket_resumed' => 'Ticket berhasil dilanjutkan.',
    'ticket_closed' => 'Ticket berhasil ditutup.',
    'ticket_reopened' => 'Ticket berhasil dibuka kembali menjadi open.',
    'ticket_pending_interval_deleted' => 'Interval pending berhasil dihapus.',

    'cid_created' => 'CID berhasil ditambahkan.',
    'cid_updated' => 'CID berhasil diperbarui.',
    'cid_deleted' => 'CID dan semua tiket terkait berhasil dihapus.',
    'cid_exists_error' => 'Gagal menambahkan CID: :cid sudah ada.',

    'user_created' => 'User berhasil ditambahkan.',
    'user_updated' => 'User berhasil diperbarui.',
    'user_deleted' => 'User berhasil dihapus.',

    'profile_updated' => 'Profil berhasil diperbarui.',

    'gamas_created' => 'GAMAS berhasil dibuat dengan :total tiket.',
    'gamas_updated' => 'GAMAS berhasil diperbarui.',
    'gamas_closed' => 'GAMAS berhasil ditutup.',
    'gamas_pending' => 'GAMAS di-pending.',
    'gamas_resumed' => 'GAMAS dilanjutkan.',
    'gamas_interval_deleted' => 'Interval pending berhasil dihapus.',
    'gamas_ticket_removed' => 'Tiket berhasil dihapus dari GAMAS.',
    'gamas_deleted' => 'GAMAS berhasil dihapus.',

    // Error notifications
    'gamas_ticket_remove_closed' => 'Tidak dapat menghapus tiket pada GAMAS yang sudah ditutup.',
    'user_self_delete' => 'Anda tidak dapat menghapus akun sendiri.',
    'ticket_closed_edit' => 'Ticket yang sudah closed tidak dapat diedit.',
];
