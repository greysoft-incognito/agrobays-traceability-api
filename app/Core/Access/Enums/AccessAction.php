<?php

namespace App\Core\Access\Enums;

/**
 * Reads and changes worth an audit line.
 */
enum AccessAction: string
{
    case PUBLIC_CRATE_READ = 'crate.public_read';
    case GENEALOGY_READ = 'genealogy.read';
    case TRACE_READ = 'trace.read';
    case IDENTITY_READ = 'identity.read';
    case MEMBER_ADDED = 'member.added';
    case MEMBER_CHANGED = 'member.changed';
    case MEMBER_REMOVED = 'member.removed';
    case VALIDATION_RUN = 'validation.run';
    case DOCUMENT_ISSUED = 'document.issued';
    case DOCUMENT_DOWNLOADED = 'document.downloaded';
    case ATTACHMENT_READ = 'attachment.read';

    /**
     * A sentence fragment that follows the viewer's name, e.g. "read genealogy of AB-0001".
     */
    public function phrase(?string $subject, bool $denied): string
    {
        return match ($this) {
            self::PUBLIC_CRATE_READ => __('Public crate page read :subject', ['subject' => $subject]),
            self::GENEALOGY_READ => __('read genealogy of :subject', ['subject' => $subject]),
            self::TRACE_READ => __('traced :subject', ['subject' => $subject]),
            self::IDENTITY_READ => $denied
                ? __('asked for identities behind :subject', ['subject' => $subject])
                : __('viewed the identity of :subject', ['subject' => $subject]),
            self::MEMBER_ADDED => __('added member :subject', ['subject' => $subject]),
            self::MEMBER_CHANGED => __('changed the access of :subject', ['subject' => $subject]),
            self::MEMBER_REMOVED => __('removed member :subject', ['subject' => $subject]),
            self::VALIDATION_RUN => __('checked :subject against its profile', ['subject' => $subject]),
            self::DOCUMENT_ISSUED => __('generated :subject', ['subject' => $subject]),
            self::DOCUMENT_DOWNLOADED => __('downloaded :subject', ['subject' => $subject]),
            self::ATTACHMENT_READ => $denied
                ? __('asked for attachment :subject', ['subject' => $subject])
                : __('opened attachment :subject', ['subject' => $subject]),
        };
    }
}
