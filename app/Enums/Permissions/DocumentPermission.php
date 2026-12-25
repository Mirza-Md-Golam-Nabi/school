<?php

namespace App\Enums\Permissions;

enum DocumentPermission: string
{
    case VIEW_ADMIT_CARDS = 'view_admit_cards';
    case CREATE_ADMIT_CARDS = 'create_admit_cards';
    case EDIT_ADMIT_CARDS = 'edit_admit_cards';
    case DELETE_ADMIT_CARDS = 'delete_admit_cards';

    case VIEW_MARKSHEETS = 'view_marksheets';
    case CREATE_MARKSHEETS = 'create_marksheets';
    case EDIT_MARKSHEETS = 'edit_marksheets';
    case DELETE_MARKSHEETS = 'delete_marksheets';

    case VIEW_TRANSFER_CERTIFICATES = 'view_transfer_certificates';
    case ISSUE_TRANSFER_CERTIFICATES = 'issue_transfer_certificates';
    case CANCEL_TRANSFER_CERTIFICATES = 'cancel_transfer_certificates';

    case VIEW_STUDENT_CERTIFICATES = 'view_student_certificates';
    case ISSUE_STUDENT_CERTIFICATES = 'issue_student_certificates';
    case CANCEL_STUDENT_CERTIFICATES = 'cancel_student_certificates';

    /**
     * Lets a class teacher issue and print certificates for the students of
     * their own class, from the teacher panel. No role has it by default.
     */
    case CLASS_TEACHER_ISSUE_CERTIFICATES = 'class_teacher_issue_certificates';
}
