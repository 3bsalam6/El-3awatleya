-- =============================================
-- العواطلية - ML Integration Schema Migration
-- Adds persistence columns for Fake Job Detection & Candidate Market Segmentation
-- =============================================
USE El3awatleya;
GO

IF COL_LENGTH('Jobs', 'MLFraudPrediction') IS NULL
BEGIN
    ALTER TABLE Jobs ADD
        MLFraudPrediction NVARCHAR(30) NULL,
        MLFraudScore FLOAT NULL,
        MLFraudScannedAt DATETIME2 NULL;
END
GO

IF COL_LENGTH('UserProfiles', 'MLSegmentID') IS NULL
BEGIN
    ALTER TABLE UserProfiles ADD
        MLSegmentID INT NULL,
        MLSegmentName NVARCHAR(150) NULL,
        MLSegmentDesc NVARCHAR(500) NULL,
        MLSegmentedAt DATETIME2 NULL;
END
GO

IF COL_LENGTH('JobApplications', 'MLMatchScore') IS NULL
BEGIN
    ALTER TABLE JobApplications ADD
        MLMatchScore FLOAT NULL,
        MLSkillsMatchPct INT NULL,
        MLMatchDetails NVARCHAR(1000) NULL,
        MLRankedAt DATETIME2 NULL;
END
GO
