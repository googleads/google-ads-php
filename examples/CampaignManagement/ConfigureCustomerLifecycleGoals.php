<?php

/**
 * Copyright 2026 Google LLC
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

namespace Google\Ads\GoogleAds\Examples\CampaignManagement;

require __DIR__ . '/../../vendor/autoload.php';

use GetOpt\GetOpt;
use Google\Ads\GoogleAds\Examples\Utils\ArgumentNames;
use Google\Ads\GoogleAds\Examples\Utils\ArgumentParser;
use Google\Ads\GoogleAds\Lib\OAuth2TokenBuilder;
use Google\Ads\GoogleAds\Lib\V26\GoogleAdsClient;
use Google\Ads\GoogleAds\Lib\V26\GoogleAdsClientBuilder;
use Google\Ads\GoogleAds\Lib\V26\GoogleAdsException;
use Google\Ads\GoogleAds\Util\FieldMasks;
use Google\Ads\GoogleAds\Util\V26\ResourceNames;
use Google\Ads\GoogleAds\V26\Common\CampaignGoalSettings\CampaignLoyaltyRetentionGoalSettings;
use Google\Ads\GoogleAds\V26\Common\CampaignGoalSettings\CampaignNewCustomerAcquisitionGoalSettings;
use Google\Ads\GoogleAds\V26\Common\CampaignGoalSettings\CampaignRetentionGoalSettings;
use Google\Ads\GoogleAds\V26\Common\CustomerLifecycleOptimizationValueSettings;
use Google\Ads\GoogleAds\V26\Common\GoalSetting\LoyaltyRetentionGoal;
use Google\Ads\GoogleAds\V26\Common\GoalSetting\NewCustomerAcquisitionGoal;
use Google\Ads\GoogleAds\V26\Common\GoalSetting\RetentionGoal;
use Google\Ads\GoogleAds\V26\Enums\CustomerLifecycleOptimizationModeEnum\CustomerLifecycleOptimizationMode;
use Google\Ads\GoogleAds\V26\Errors\GoogleAdsError;
use Google\Ads\GoogleAds\V26\Resources\CampaignGoalConfig;
use Google\Ads\GoogleAds\V26\Resources\Goal;
use Google\Ads\GoogleAds\V26\Services\CampaignGoalConfigOperation;
use Google\Ads\GoogleAds\V26\Services\GoalOperation;
use Google\Ads\GoogleAds\V26\Services\MutateCampaignGoalConfigsRequest;
use Google\Ads\GoogleAds\V26\Services\MutateGoalsRequest;
use Google\ApiCore\ApiException;

/**
 * This example configures account-level customer lifecycle goals (New Customer Acquisition,
 * Customer Retention, and Loyalty Retention) using GoalService and attaches campaign-level
 * configurations using CampaignGoalConfigService.
 *
 * Note: If your account uses cross-account conversion tracking, configure account-level Goal
 * resources in the conversion manager account while keeping CampaignGoalConfig resources in the
 * client advertising account.
 */
class ConfigureCustomerLifecycleGoals
{
    private const CUSTOMER_ID = 'INSERT_CUSTOMER_ID_HERE';
    private const CAMPAIGN_ID = 'INSERT_CAMPAIGN_ID_HERE';

    public static function main()
    {
        // Either pass the required parameters for this example on the command line, or insert them
        // into the constants above.
        $options = (new ArgumentParser())->parseCommandArguments(
            [
                ArgumentNames::CUSTOMER_ID => GetOpt::REQUIRED_ARGUMENT,
                ArgumentNames::CAMPAIGN_ID => GetOpt::REQUIRED_ARGUMENT
            ]
        );

        // Generate a refreshable OAuth2 credential for authentication.
        $oAuth2Credential = (new OAuth2TokenBuilder())->fromFile()->build();

        // Construct a Google Ads client configured from a properties file and the
        // OAuth2 credentials above.
        $googleAdsClient = (new GoogleAdsClientBuilder())
            ->fromFile()
            ->withOAuth2Credential($oAuth2Credential)
            ->build();

        try {
            self::runExample(
                $googleAdsClient,
                $options[ArgumentNames::CUSTOMER_ID] ?: self::CUSTOMER_ID,
                $options[ArgumentNames::CAMPAIGN_ID] ?: self::CAMPAIGN_ID
            );
        } catch (GoogleAdsException $googleAdsException) {
            printf(
                "Request with ID '%s' has failed.%sGoogle Ads failure details:%s",
                $googleAdsException->getRequestId(),
                PHP_EOL,
                PHP_EOL
            );
            foreach ($googleAdsException->getGoogleAdsFailure()->getErrors() as $error) {
                /** @var GoogleAdsError $error */
                printf(
                    "\t%s: %s%s",
                    $error->getErrorCode()->getErrorCode(),
                    $error->getMessage(),
                    PHP_EOL
                );
            }
            exit(1);
        } catch (ApiException $apiException) {
            printf(
                "ApiException was thrown with message '%s'.%s",
                $apiException->getMessage(),
                PHP_EOL
            );
            exit(1);
        }
    }

    /**
     * Runs the example.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @param int $campaignId the campaign ID to attach the lifecycle goal config to
     * @param bool $configureRetentionGoal whether to also configure a Customer Retention goal
     * @param bool $configureLoyaltyGoal whether to also configure a Loyalty Retention goal
     */
    public static function runExample(
        GoogleAdsClient $googleAdsClient,
        int $customerId,
        int $campaignId,
        bool $configureRetentionGoal = false,
        bool $configureLoyaltyGoal = false
    ) {
        $campaignResourceName = ResourceNames::forCampaign($customerId, $campaignId);

        $ncaGoalResourceName = self::createNcaGoal($googleAdsClient, $customerId);
        self::updateNcaGoal($googleAdsClient, $customerId, $ncaGoalResourceName);
        self::createCampaignNcaConfig(
            $googleAdsClient,
            $customerId,
            $ncaGoalResourceName,
            $campaignResourceName
        );

        if ($configureRetentionGoal) {
            $retentionGoalResourceName = self::createRetentionGoal($googleAdsClient, $customerId);
            self::createCampaignRetentionConfig(
                $googleAdsClient,
                $customerId,
                $retentionGoalResourceName,
                $campaignResourceName
            );
        }

        if ($configureLoyaltyGoal) {
            $loyaltyGoalResourceName =
                self::createLoyaltyRetentionGoal($googleAdsClient, $customerId);
            self::createCampaignLoyaltyRetentionConfig(
                $googleAdsClient,
                $customerId,
                $loyaltyGoalResourceName,
                $campaignResourceName
            );
        }
    }

    /**
     * Creates an account-level New Customer Acquisition (NCA) goal.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @return string the resource name of the created Goal
     */
    // [START create_nca_goal]
    private static function createNcaGoal(
        GoogleAdsClient $googleAdsClient,
        int $customerId
    ): string {
        // Do not set goal_type; it is output-only and inferred from
        // new_customer_acquisition_goal_settings.
        $goal = new Goal(
            [
                'new_customer_acquisition_goal_settings' => new NewCustomerAcquisitionGoal(
                    [
                        'value_settings' => new CustomerLifecycleOptimizationValueSettings(
                            [
                                'additional_value' => 50.0,
                                // High lifetime value must be greater than additional_value.
                                'additional_high_lifetime_value' => 100.0
                            ]
                        )
                    ]
                )
            ]
        );

        $operation = new GoalOperation();
        $operation->setCreate($goal);

        $goalServiceClient = $googleAdsClient->getGoalServiceClient();
        $response = $goalServiceClient->mutateGoals(
            MutateGoalsRequest::build($customerId, [$operation])
        );
        $resourceName = $response->getResults()[0]->getResourceName();
        printf("Created New Customer Acquisition goal: '%s'.%s", $resourceName, PHP_EOL);
        return $resourceName;
    }
    // [END create_nca_goal]

    /**
     * Updates value settings on an existing New Customer Acquisition goal.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @param string $goalResourceName the resource name of the existing NCA Goal
     */
    // [START update_nca_goal]
    private static function updateNcaGoal(
        GoogleAdsClient $googleAdsClient,
        int $customerId,
        string $goalResourceName
    ): void {
        $goal = new Goal(
            [
                'resource_name' => $goalResourceName,
                'new_customer_acquisition_goal_settings' => new NewCustomerAcquisitionGoal(
                    [
                        'value_settings' => new CustomerLifecycleOptimizationValueSettings(
                            [
                                'additional_value' => 55.0,
                                'additional_high_lifetime_value' => 110.0
                            ]
                        )
                    ]
                )
            ]
        );

        $operation = new GoalOperation();
        $operation->setUpdate($goal);
        $operation->setUpdateMask(FieldMasks::allSetFieldsOf($goal));

        $goalServiceClient = $googleAdsClient->getGoalServiceClient();
        $response = $goalServiceClient->mutateGoals(
            MutateGoalsRequest::build($customerId, [$operation])
        );
        printf(
            "Updated New Customer Acquisition goal: '%s'.%s",
            $response->getResults()[0]->getResourceName(),
            PHP_EOL
        );
    }
    // [END update_nca_goal]

    /**
     * Creates an account-level Customer Retention goal.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @return string the resource name of the created Goal
     */
    // [START create_retention_goal]
    private static function createRetentionGoal(
        GoogleAdsClient $googleAdsClient,
        int $customerId
    ): string {
        // Do not set goal_type; it is output-only and inferred from retention_goal_settings.
        $goal = new Goal(
            [
                'retention_goal_settings' => new RetentionGoal(
                    [
                        'value_settings' => new CustomerLifecycleOptimizationValueSettings(
                            [
                                'additional_value' => 50.0,
                                'additional_high_lifetime_value' => 100.0
                            ]
                        )
                    ]
                )
            ]
        );

        $operation = new GoalOperation();
        $operation->setCreate($goal);

        $goalServiceClient = $googleAdsClient->getGoalServiceClient();
        $response = $goalServiceClient->mutateGoals(
            MutateGoalsRequest::build($customerId, [$operation])
        );
        $resourceName = $response->getResults()[0]->getResourceName();
        printf("Created Customer Retention goal: '%s'.%s", $resourceName, PHP_EOL);
        return $resourceName;
    }
    // [END create_retention_goal]

    /**
     * Creates an account-level Loyalty Retention goal.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @return string the resource name of the created Goal
     */
    // [START create_loyalty_retention_goal]
    private static function createLoyaltyRetentionGoal(
        GoogleAdsClient $googleAdsClient,
        int $customerId
    ): string {
        // Do not set goal_type; it is output-only and inferred from
        // loyalty_retention_goal_settings.
        $goal = new Goal(
            [
                'loyalty_retention_goal_settings' => new LoyaltyRetentionGoal(
                    [
                        'value_settings' => new CustomerLifecycleOptimizationValueSettings(
                            [
                                'value_multiplier' => 1.5
                            ]
                        )
                    ]
                )
            ]
        );

        $operation = new GoalOperation();
        $operation->setCreate($goal);

        $goalServiceClient = $googleAdsClient->getGoalServiceClient();
        $response = $goalServiceClient->mutateGoals(
            MutateGoalsRequest::build($customerId, [$operation])
        );
        $resourceName = $response->getResults()[0]->getResourceName();
        printf("Created Loyalty Retention goal: '%s'.%s", $resourceName, PHP_EOL);
        return $resourceName;
    }
    // [END create_loyalty_retention_goal]

    /**
     * Creates a CampaignGoalConfig for New Customer Acquisition (NCA).
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @param string $goalResourceName the resource name of an existing NCA Goal
     * @param string $campaignResourceName the resource name of an existing Campaign
     */
    // [START create_campaign_nca_config]
    private static function createCampaignNcaConfig(
        GoogleAdsClient $googleAdsClient,
        int $customerId,
        string $goalResourceName,
        string $campaignResourceName
    ): void {
        $goalConfig = new CampaignGoalConfig(
            [
                'campaign' => $campaignResourceName,
                'goal' => $goalResourceName,
                'campaign_new_customer_acquisition_settings' =>
                    new CampaignNewCustomerAcquisitionGoalSettings(
                        [
                            // Set the target option to target both new and existing customers.
                            'target_option' => CustomerLifecycleOptimizationMode::TARGET_ALL,
                            // Optionally override value settings.
                            'value_settings_override' =>
                                new CustomerLifecycleOptimizationValueSettings(
                                    [
                                        'additional_value' => 60.0
                                    ]
                                )
                        ]
                    )
            ]
        );

        $operation = new CampaignGoalConfigOperation();
        $operation->setCreate($goalConfig);

        $campaignGoalConfigServiceClient = $googleAdsClient->getCampaignGoalConfigServiceClient();
        $response = $campaignGoalConfigServiceClient->mutateCampaignGoalConfigs(
            MutateCampaignGoalConfigsRequest::build($customerId, [$operation])
        );
        printf(
            "Created campaign NCA goal config: '%s'.%s",
            $response->getResults()[0]->getResourceName(),
            PHP_EOL
        );
    }
    // [END create_campaign_nca_config]

    /**
     * Creates a CampaignGoalConfig for Customer Retention.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @param string $goalResourceName the resource name of an existing Retention Goal
     * @param string $campaignResourceName the resource name of an existing Campaign
     */
    // [START create_campaign_retention_config]
    private static function createCampaignRetentionConfig(
        GoogleAdsClient $googleAdsClient,
        int $customerId,
        string $goalResourceName,
        string $campaignResourceName
    ): void {
        $goalConfig = new CampaignGoalConfig(
            [
                'campaign' => $campaignResourceName,
                'goal' => $goalResourceName,
                'campaign_retention_settings' => new CampaignRetentionGoalSettings(
                    [
                        // To bid only for existing or lapsed customers, set TARGET_SPECIFIC
                        // instead.
                        'target_option' => CustomerLifecycleOptimizationMode::TARGET_ALL
                    ]
                )
            ]
        );

        $operation = new CampaignGoalConfigOperation();
        $operation->setCreate($goalConfig);

        $campaignGoalConfigServiceClient = $googleAdsClient->getCampaignGoalConfigServiceClient();
        $response = $campaignGoalConfigServiceClient->mutateCampaignGoalConfigs(
            MutateCampaignGoalConfigsRequest::build($customerId, [$operation])
        );
        printf(
            "Created campaign retention goal config: '%s'.%s",
            $response->getResults()[0]->getResourceName(),
            PHP_EOL
        );
    }
    // [END create_campaign_retention_config]

    /**
     * Creates a CampaignGoalConfig for Loyalty Retention.
     *
     * @param GoogleAdsClient $googleAdsClient the Google Ads API client
     * @param int $customerId the customer ID
     * @param string $goalResourceName the resource name of an existing Loyalty Goal
     * @param string $campaignResourceName the resource name of an existing Campaign
     */
    // [START create_campaign_loyalty_retention_config]
    private static function createCampaignLoyaltyRetentionConfig(
        GoogleAdsClient $googleAdsClient,
        int $customerId,
        string $goalResourceName,
        string $campaignResourceName
    ): void {
        $goalConfig = new CampaignGoalConfig(
            [
                'campaign' => $campaignResourceName,
                'goal' => $goalResourceName,
                'campaign_loyalty_retention_settings' =>
                    new CampaignLoyaltyRetentionGoalSettings(
                        [
                            // Enable bid adjustments and targeted loyalty benefits in PLAs.
                            'enable_bid_adjustments_for_loyalty_members' => true,
                            'show_targeted_loyalty_member_benefits_in_pla' => true
                        ]
                    )
            ]
        );

        $operation = new CampaignGoalConfigOperation();
        $operation->setCreate($goalConfig);

        $campaignGoalConfigServiceClient = $googleAdsClient->getCampaignGoalConfigServiceClient();
        $response = $campaignGoalConfigServiceClient->mutateCampaignGoalConfigs(
            MutateCampaignGoalConfigsRequest::build($customerId, [$operation])
        );
        printf(
            "Created campaign loyalty retention goal config: '%s'.%s",
            $response->getResults()[0]->getResourceName(),
            PHP_EOL
        );
    }
    // [END create_campaign_loyalty_retention_config]
}

ConfigureCustomerLifecycleGoals::main();
