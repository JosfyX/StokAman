pipeline {
    agent any
    
    environment {
        DOCKERHUB_CREDS = 'dockerhub-credentials'
        DOCKERHUB_USER  = 'zaychxx' 
        IMAGE_NAME      = "${DOCKERHUB_USER}/stokaman"
        IMAGE_TAG       = "${env.BUILD_NUMBER}"
        APP_PORT        = '8000'
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Test') {
            steps {
                sh 'docker build --target test -t "${IMAGE_NAME}:test" .'
            }
        }

        stage('Build Image') {
            steps {
                sh 'docker build -t "${IMAGE_NAME}:${IMAGE_TAG}" -t "${IMAGE_NAME}:latest" .'
            }
        }

        stage('Security Scan (Trivy)') {
            steps {
                script {
                    def status = sh(
                        returnStatus: true,
                        script: '''#!/bin/bash
                            set -o pipefail
                            docker run --rm \
                              -v /var/run/docker.sock:/var/run/docker.sock \
                              aquasec/trivy:latest image \
                              --exit-code 1 --severity HIGH,CRITICAL \
                              "${IMAGE_NAME}:${IMAGE_TAG}" | tee trivy-report.txt
                        '''
                    )
                    archiveArtifacts artifacts: 'trivy-report.txt', fingerprint: true
                    if (status != 0) {
                        unstable('Trivy menemukan kerentanan HIGH/CRITICAL — lihat arsip trivy-report.txt')
                    }
                }
            }
        }

        stage('Push Image') {
            steps {
                withCredentials([usernamePassword(credentialsId: env.DOCKERHUB_CREDS, usernameVariable: 'USER', passwordVariable: 'PASS')]) {
                    sh '''
                        printf '%s\n' "$PASS" | docker login -u "$USER" --password-stdin
                        docker push "${IMAGE_NAME}:${IMAGE_TAG}"
                        docker push "${IMAGE_NAME}:latest"
                    '''
                }
            }
        }

        stage('Deploy') {
            steps {
                withCredentials([file(credentialsId: 'stokaman-env', variable: 'ENV_FILE')]) {
                    sh '''
                        cp "$ENV_FILE" .env
                        export DOCKERHUB_USERNAME="${DOCKERHUB_USER}"
                        export APP_IMAGE_TAG="${IMAGE_TAG}"
                        docker compose --env-file .env pull app
                        docker compose --env-file .env up -d --wait
                        docker compose --env-file .env exec -T app php artisan migrate --force
                    '''
                }
            }
        }

        stage('Smoke Test') {
            steps {
                sh 'curl -fsS --retry 10 --retry-delay 2 --retry-connrefused "http://localhost:${APP_PORT}/health"'
            }
        }
    }

    post {
        always {
            sh '''
                rm -f .env trivy-report.txt
                docker logout || true
                docker rmi "${IMAGE_NAME}:${IMAGE_TAG}" "${IMAGE_NAME}:test" 2>/dev/null || true
            '''
        }
        success {
            echo 'Pipeline sukses: StokAman berhasil di-deploy!'
        }
        unstable {
            echo 'Pipeline UNSTABLE: StokAman ter-deploy, tetapi Trivy menemukan kerentanan HIGH/CRITICAL.'
        }
        failure {
            echo 'Pipeline gagal: cek stage yang merah untuk detailnya.'
        }
    }
}
