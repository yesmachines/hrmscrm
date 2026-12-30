<?php

namespace App\Support;

enum NotificationType: string
{
    case LeaveSubmitted = 'leave.submitted';
    case LeaveApproved = 'leave.approved';
    case LeaveRejected = 'leave.rejected';
    case LeaveCancelled = 'leave.cancelled';
    case LeaveSubmittedOnBehalf = 'leave.submitted_on_behalf';
    case LeaveApprovedOnBehalf = 'leave.approved_on_behalf';
    case LeaveHandoverAssigned = 'leave.handover_assigned';
    case LeaveHandoverCancelled = 'leave.handover_cancelled';

    case WfhSubmitted = 'wfh.submitted';
    case WfhApproved = 'wfh.approved';
    case WfhRejected = 'wfh.rejected';
    case WfhCancelled = 'wfh.cancelled';
    case WfhSubmittedOnBehalf = 'wfh.submitted_on_behalf';
    case WfhApprovedOnBehalf = 'wfh.approved_on_behalf';

    case BenefitSubmitted = 'benefit.submitted';
    case BenefitApproved = 'benefit.approved';
    case BenefitRejected = 'benefit.rejected';
    case BenefitPaid = 'benefit.paid';
    case BenefitClaimFormExpired = 'benefit.claim_form_expired';

    case DocumentSubmitted = 'document.submitted';
    case DocumentUploaded = 'document.uploaded';
    case DocumentApproved = 'document.approved';
    case DocumentRejected = 'document.rejected';
    case DocumentExpiring = 'document.expiring';
    case DocumentExpired = 'document.expired';
    case DocumentHrCriticalExpiring = 'document.hr_critical_expiring';
    case DocumentHrExpired = 'document.hr_expired';
    case DocumentPolicyPublished = 'document.policy_published';

    case LetterSubmitted = 'letter.submitted';
    case LetterApproved = 'letter.approved';
    case LetterRejected = 'letter.rejected';

    case SalaryPublished = 'salary.published';

    case AssetRequestSubmitted = 'asset_request.submitted';
    case AssetRequestUpdated = 'asset_request.updated';
    case AssetAssigned = 'asset.assigned';

    case VisitSubmitted = 'visit.submitted';
    case VisitApproved = 'visit.approved';
    case VisitRejected = 'visit.rejected';

    case RewardSubmitted = 'reward.submitted';
    case RewardApproved = 'reward.approved';
    case RewardRejected = 'reward.rejected';
    case RewardPaid = 'reward.paid';

    case IdeaSubmitted = 'idea.submitted';
    case IdeaStatusUpdated = 'idea.status_updated';

    case EventPublished = 'event.published';

    case SocialModerated = 'social.moderated';

    public function module(): NotificationModule
    {
        return match ($this) {
            self::LeaveSubmitted,
            self::LeaveApproved,
            self::LeaveRejected,
            self::LeaveCancelled,
            self::LeaveSubmittedOnBehalf,
            self::LeaveApprovedOnBehalf,
            self::LeaveHandoverAssigned,
            self::LeaveHandoverCancelled => NotificationModule::Leave,

            self::WfhSubmitted,
            self::WfhApproved,
            self::WfhRejected,
            self::WfhCancelled,
            self::WfhSubmittedOnBehalf,
            self::WfhApprovedOnBehalf => NotificationModule::Wfh,

            self::BenefitSubmitted,
            self::BenefitApproved,
            self::BenefitRejected,
            self::BenefitPaid,
            self::BenefitClaimFormExpired => NotificationModule::Benefit,

            self::DocumentSubmitted,
            self::DocumentUploaded,
            self::DocumentApproved,
            self::DocumentRejected,
            self::DocumentExpiring,
            self::DocumentExpired,
            self::DocumentHrCriticalExpiring,
            self::DocumentHrExpired,
            self::DocumentPolicyPublished => NotificationModule::Document,

            self::LetterSubmitted,
            self::LetterApproved,
            self::LetterRejected => NotificationModule::Letter,

            self::SalaryPublished => NotificationModule::Salary,

            self::AssetRequestSubmitted,
            self::AssetRequestUpdated,
            self::AssetAssigned => NotificationModule::Asset,

            self::VisitSubmitted,
            self::VisitApproved,
            self::VisitRejected => NotificationModule::Visit,

            self::RewardSubmitted,
            self::RewardApproved,
            self::RewardRejected,
            self::RewardPaid => NotificationModule::Reward,

            self::IdeaSubmitted,
            self::IdeaStatusUpdated => NotificationModule::Idea,

            self::EventPublished => NotificationModule::Event,

            self::SocialModerated => NotificationModule::Social,
        };
    }

    public function recipientType(): NotificationRecipientType
    {
        return match ($this) {
            self::LeaveSubmitted,
            self::LeaveCancelled,
            self::WfhSubmitted,
            self::WfhCancelled,
            self::BenefitSubmitted,
            self::DocumentSubmitted,
            self::DocumentHrCriticalExpiring,
            self::DocumentHrExpired,
            self::LetterSubmitted,
            self::AssetRequestSubmitted,
            self::VisitSubmitted,
            self::RewardSubmitted,
            self::IdeaSubmitted => NotificationRecipientType::Hr,

            default => NotificationRecipientType::Employee,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::LeaveSubmitted => 'Leave Submitted',
            self::LeaveApproved => 'Leave Approved',
            self::LeaveRejected => 'Leave Rejected',
            self::LeaveCancelled => 'Leave Cancelled',
            self::LeaveSubmittedOnBehalf => 'Leave Submitted on Behalf',
            self::LeaveApprovedOnBehalf => 'Leave Approved on Behalf',
            self::LeaveHandoverAssigned => 'Handover Assigned',
            self::LeaveHandoverCancelled => 'Handover Cancelled',

            self::WfhSubmitted => 'WFH Submitted',
            self::WfhApproved => 'WFH Approved',
            self::WfhRejected => 'WFH Rejected',
            self::WfhCancelled => 'WFH Cancelled',
            self::WfhSubmittedOnBehalf => 'WFH Submitted on Behalf',
            self::WfhApprovedOnBehalf => 'WFH Approved on Behalf',

            self::BenefitSubmitted => 'Benefit Claim Submitted',
            self::BenefitApproved => 'Benefit Claim Approved',
            self::BenefitRejected => 'Benefit Claim Rejected',
            self::BenefitPaid => 'Benefit Claim Paid',
            self::BenefitClaimFormExpired => 'Benefit Claim Form Expired',

            self::DocumentSubmitted => 'Document Submitted',
            self::DocumentUploaded => 'Document Uploaded',
            self::DocumentApproved => 'Document Approved',
            self::DocumentRejected => 'Document Rejected',
            self::DocumentExpiring => 'Document Expiring Soon',
            self::DocumentExpired => 'Document Expired',
            self::DocumentHrCriticalExpiring => 'Employee Document Critical Expiry',
            self::DocumentHrExpired => 'Employee Document Expired',
            self::DocumentPolicyPublished => 'HR Policy Published',

            self::LetterSubmitted => 'Letter Request Submitted',
            self::LetterApproved => 'Letter Request Approved',
            self::LetterRejected => 'Letter Request Rejected',

            self::SalaryPublished => 'Salary Statement Available',

            self::AssetRequestSubmitted => 'Asset Request Submitted',
            self::AssetRequestUpdated => 'Asset Request Updated',
            self::AssetAssigned => 'Asset Assigned',

            self::VisitSubmitted => 'Visit Request Submitted',
            self::VisitApproved => 'Visit Request Approved',
            self::VisitRejected => 'Visit Request Rejected',

            self::RewardSubmitted => 'Reward Claim Submitted',
            self::RewardApproved => 'Reward Claim Approved',
            self::RewardRejected => 'Reward Claim Rejected',
            self::RewardPaid => 'Reward Claim Paid',

            self::IdeaSubmitted => 'Idea Submitted',
            self::IdeaStatusUpdated => 'Idea Status Updated',

            self::EventPublished => 'Event Published',

            self::SocialModerated => 'Social Post Moderated',
        };
    }

    /**
     * @return list<array{value: string, label: string, module: string, recipient_type: string}>
     */
    public static function options(?NotificationRecipientType $recipientType = null): array
    {
        $cases = $recipientType === null
            ? self::cases()
            : array_values(array_filter(
                self::cases(),
                fn (self $case): bool => $case->recipientType() === $recipientType,
            ));

        return array_map(
            fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'module' => $case->module()->value,
                'recipient_type' => $case->recipientType()->value,
            ],
            $cases,
        );
    }
}
