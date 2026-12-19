<?php

namespace App\Enums\Permissions;

enum AcademicPermission: string
{
    case VIEW_ACADEMIC = 'view_academic';
    case CREATE_ACADEMIC = 'create_academic';
    case EDIT_ACADEMIC = 'edit_academic';
    case DELETE_ACADEMIC = 'delete_academic';
    case FORCE_DELETE_ACADEMIC = 'force_delete_academic';
    case RESTORE_ACADEMIC = 'restore_academic';
    case SEND_EXAM_NOTIFICATIONS = 'send_exam_notifications';

    /**
     * Lets a class teacher enter and change the marks of every subject in
     * their own class's exams, not only the subjects they teach (see
     * ClassTeacherAccess). The teacher role has it by default, given once by
     * a migration; the admin can take it away in Roles.
     */
    case CLASS_TEACHER_EDIT_ALL_MARKS = 'class_teacher_edit_all_marks';
}
